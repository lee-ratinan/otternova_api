<?php

namespace App\Models;

use App\Libraries\ActivityLog;
use CodeIgniter\Model;

/**
 * The announcements of Otternova's staff (announcement, with the message in each language in
 * announcement_translation); see the CreateAnnouncementTables migration. A published one is shown as a line at the
 * top of the marketplace's own pages (audience M) or of the Client app (B) from starts_at until ends_at. What the
 * apps get is cached per audience and language (live()); every staff write makes those stale.
 */
class AnnouncementModel extends Model
{
    use PublicIdTrait;
    use TransactionTrait;
    use TranslationWriteTrait;

    /** audience */
    public const AUDIENCE_MART     = 'M';
    public const AUDIENCE_BUSINESS = 'B';
    public const AUDIENCES         = [self::AUDIENCE_MART, self::AUDIENCE_BUSINESS];

    /** status */
    public const STATUS_DRAFT     = 'D';
    public const STATUS_PUBLISHED = 'P';
    public const STATUS_WITHDRAWN = 'W';

    /** state, worked out from status and the time window, for the staff list */
    public const STATE_DRAFT     = 'D';
    public const STATE_SCHEDULED = 'S';
    public const STATE_LIVE      = 'L';
    public const STATE_ENDED     = 'E';
    public const STATE_WITHDRAWN = 'W';

    /** The language every announcement must have, shown wherever a language has no message of its own */
    public const FALLBACK_LOCALE = 'en-US';

    public const MESSAGE_MAX_LENGTH = 300;
    public const LINK_MAX_LENGTH    = 500;

    /** The most announcements an app shows at once */
    public const LIVE_LIMIT = 3;

    /** The longest an app's answer is cached, in seconds; shorter when one starts or ends sooner */
    private const CACHE_TTL     = 300;
    private const CACHE_PREFIX  = 'announcements_';
    private const TRANSLATIONS  = 'announcement_translation';

    protected $table            = 'announcement';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['public_id', 'audience', 'status', 'starts_at', 'ends_at', 'link_url', 'created_by_acc', 'updated_by_acc'];
    protected $useTimestamps    = false; // maintained here and by the database

    /** public_id: CHAR(8), see PublicIdTrait */
    protected int $publicIdLength = 8;
    protected $beforeInsert       = ['fillPublicId'];

    // ---- the apps ----

    /**
     * The announcements of an audience shown now, in a language (English where it has none), the latest to start
     * first. Cached until the next one starts or ends, at most CACHE_TTL.
     * @param string $audience AUDIENCE_*
     * @param string $locale
     * @param string $now UTC, Y-m-d H:i:s
     * @return list<array{public_id: string, message: string, link_url: string|null, starts_at: string, ends_at: string|null}>
     */
    public function live(string $audience, string $locale, string $now): array
    {
        $cache = cache();
        $key   = self::CACHE_PREFIX . $audience . '_' . $this->cacheVersion() . '_' . preg_replace('/[^A-Za-z0-9-]/', '', $locale);
        $hit   = $cache->get($key);
        if (is_array($hit)) {
            return $hit;
        }

        $rows = $this->db->table($this->table)
            ->select('id, public_id, link_url, starts_at, ends_at')
            ->where('audience', $audience)
            ->where('status', self::STATUS_PUBLISHED)
            ->where('starts_at <=', $now)
            ->groupStart()->where('ends_at', null)->orWhere('ends_at >', $now)->groupEnd()
            ->orderBy('starts_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(self::LIVE_LIMIT)
            ->get()
            ->getResultArray();
        $texts = $this->translationsOf(self::TRANSLATIONS, 'announcement_id', array_map('intval', array_column($rows, 'id')), ['message']);
        $live  = array_map(static function (array $row) use ($texts, $locale): array {
            $mine = $texts[(int) $row['id']] ?? [];
            unset($row['id']);

            return ['message' => (string) (($mine[$locale] ?? $mine[self::FALLBACK_LOCALE] ?? ['message' => ''])['message'])] + $row;
        }, $rows);
        $live = array_values(array_filter($live, static fn (array $row): bool => $row['message'] !== ''));

        $cache->save($key, $live, $this->secondsUntilNextChange($audience, $now));

        return $live;
    }

    /**
     * How long live() may cache: until the next published announcement of the audience starts or ends
     * @param string $audience
     * @param string $now
     * @return int
     */
    private function secondsUntilNextChange(string $audience, string $now): int
    {
        $next = null;
        foreach (['starts_at', 'ends_at'] as $column) {
            $row = $this->db->table($this->table)->selectMin($column, 'at')
                ->where('audience', $audience)->where('status', self::STATUS_PUBLISHED)->where($column . ' >', $now)
                ->get()->getRowArray();
            if (! empty($row['at']) && ($next === null || $row['at'] < $next)) {
                $next = $row['at'];
            }
        }
        if ($next === null) {
            return self::CACHE_TTL;
        }

        return max(1, min(self::CACHE_TTL, strtotime($next . ' UTC') - strtotime($now . ' UTC')));
    }

    /** The token in the cache keys of live(), changed by forgetLive() */
    private function cacheVersion(): string
    {
        $version = cache()->get(self::CACHE_PREFIX . 'version');
        if (! is_string($version)) {
            $version = bin2hex(random_bytes(4));
            cache()->save(self::CACHE_PREFIX . 'version', $version, 30 * 86400);
        }

        return $version;
    }

    /** Makes every cached answer of live() stale */
    public function forgetLive(): void
    {
        cache()->save(self::CACHE_PREFIX . 'version', bin2hex(random_bytes(4)), 30 * 86400);
    }

    // ---- the Admin app ----

    /**
     * The state of an announcement at a moment
     * @param array  $row announcement row
     * @param string $now UTC
     * @return string STATE_*
     */
    public static function stateOf(array $row, string $now): string
    {
        return match (true) {
            $row['status'] === self::STATUS_DRAFT     => self::STATE_DRAFT,
            $row['status'] === self::STATUS_WITHDRAWN => self::STATE_WITHDRAWN,
            $row['starts_at'] > $now                  => self::STATE_SCHEDULED,
            $row['ends_at'] !== null && $row['ends_at'] <= $now => self::STATE_ENDED,
            default                                   => self::STATE_LIVE,
        };
    }

    /**
     * Every announcement for the staff list, the latest to start first, with its English message, its languages and
     * its state at $now
     * @param string $now UTC
     * @return list<array>
     */
    public function listForStaff(string $now): array
    {
        $rows = $this->db->table($this->table . ' n')
            ->select('n.id, n.public_id, n.audience, n.status, n.starts_at, n.ends_at, n.link_url, n.created_at, n.updated_at, a.full_name AS updated_by')
            ->join('auth_master a', 'a.id = n.updated_by_acc', 'left')
            ->orderBy('n.starts_at', 'DESC')
            ->orderBy('n.id', 'DESC')
            ->get()
            ->getResultArray();
        $texts = $this->translationsOf(self::TRANSLATIONS, 'announcement_id', array_map('intval', array_column($rows, 'id')), ['message']);

        return array_map(static function (array $row) use ($texts, $now): array {
            $mine = $texts[(int) $row['id']] ?? [];
            unset($row['id']);

            return $row + [
                'state'     => self::stateOf($row, $now),
                'message'   => (string) ($mine[self::FALLBACK_LOCALE]['message'] ?? ''),
                'languages' => array_keys($mine),
            ];
        }, $rows);
    }

    /**
     * One announcement with its messages in every language, or null
     * @param string $publicId
     * @param string $now UTC
     * @return array|null {..., state, messages: {language_code: message}}
     */
    public function oneForStaff(string $publicId, string $now): ?array
    {
        $row = $this->findByPublicId($publicId);
        if ($row === null) {
            return null;
        }
        $texts = $this->translationsOf(self::TRANSLATIONS, 'announcement_id', [(int) $row['id']], ['message'])[(int) $row['id']] ?? [];
        unset($row['id'], $row['created_by_acc'], $row['updated_by_acc']);

        return $row + ['state' => self::stateOf($row, $now), 'messages' => self::flatTranslations($texts, 'message')];
    }

    /**
     * Create (no $existing) or update an announcement with its messages; the languages $messages leaves out are deleted
     * @param array|null $existing announcement row
     * @param array      $fields   audience, status, starts_at, ends_at, link_url
     * @param array<string, string> $messages language_code => message
     * @param int        $actorId
     * @return string public_id
     */
    public function saveAnnouncement(?array $existing, array $fields, array $messages, int $actorId): string
    {
        $log  = new ActivityLog();
        $new  = array_map(static fn (string $message): array => ['message' => $message], $messages);
        $save = function (string $publicId) use ($existing, $fields, $new, $actorId, $log): string {
            $now = gmdate('Y-m-d H:i:s');
            if ($existing === null) {
                $row = ['public_id' => $publicId] + $fields + ['created_by_acc' => $actorId, 'updated_by_acc' => $actorId];
                $this->db->table($this->table)->insert($row);
                $id = (int) $this->db->insertID();
                $log->inserted($actorId, 'Created announcement ' . $publicId, $this->table, $id, $row);
                $stored = [];
            } else {
                $id      = (int) $existing['id'];
                $changes = ActivityLog::changes($existing, $fields);
                if ($changes !== []) {
                    $changes += ['updated_by_acc' => $actorId, 'updated_at' => $now];
                    $this->db->table($this->table)->where('id', $id)->update($changes);
                    $log->updated($actorId, 'Changed announcement ' . $publicId, $this->table, $id, $existing, $changes);
                }
                $stored = $this->translationsOf(self::TRANSLATIONS, 'announcement_id', [$id], ['message'])[$id] ?? [];
                // a change of the messages alone still shows who changed it last
                if ($changes === [] && $stored != $new) {
                    $this->db->table($this->table)->where('id', $id)->update(['updated_by_acc' => $actorId, 'updated_at' => $now]);
                }
            }
            $this->writeTranslations(self::TRANSLATIONS, 'announcement_id', $id, 'announcement ' . $publicId, $stored, $new, $actorId, $log, true);

            return $publicId;
        };

        $publicId = $existing === null
            ? $this->withPublicId(fn (string $publicId) => $this->inTransaction(static fn () => $save($publicId)))
            : $this->inTransaction(static fn () => $save($existing['public_id']));
        $this->forgetLive();

        return $publicId;
    }

    /**
     * Withdraw a published announcement: it is no longer shown, and can be published again by saving it
     * @param array $row announcement row
     * @param int   $actorId
     * @return void
     */
    public function withdraw(array $row, int $actorId): void
    {
        $changes = ['status' => self::STATUS_WITHDRAWN, 'updated_by_acc' => $actorId, 'updated_at' => gmdate('Y-m-d H:i:s')];
        $this->db->table($this->table)->where('id', $row['id'])->update($changes);
        (new ActivityLog())->updated($actorId, 'Withdrew announcement ' . $row['public_id'], $this->table, (int) $row['id'], $row, $changes);
        $this->forgetLive();
    }

    /**
     * Delete a draft or withdrawn announcement with its messages
     * @param array $row announcement row
     * @param int   $actorId
     * @return void
     */
    public function deleteAnnouncement(array $row, int $actorId): void
    {
        $log = new ActivityLog();
        $this->inTransaction(function () use ($row, $actorId, $log) {
            $this->db->table(self::TRANSLATIONS)->where('announcement_id', $row['id'])->delete();
            $this->db->table($this->table)->where('id', $row['id'])->delete();
            $log->deleted($actorId, 'Deleted announcement ' . $row['public_id'], $this->table, (int) $row['id'], $row);
        });
        $this->forgetLive();
    }
}

<?php

namespace App\Models;

use App\Controllers\Images;
use App\Libraries\ActivityLog;
use App\Libraries\UploadedImage;
use CodeIgniter\Model;
use Config\PlanLimits;
use Throwable;

/**
 * The promotion a business shows on its own mart pages (business_promotion, with its texts and images per language in
 * business_promotion_translation); see the CreateBusinessPromotionTables migration. A business has one at a time:
 * starting a new one deletes the old one, and one that has ended is deleted, each with its images, so neither its
 * texts nor its files can be used again. What the mart gets is cached per business (shownOn()), until it starts or
 * ends, at most CACHE_TTL; every write of the business makes it stale.
 */
class BusinessPromotionModel extends Model
{
    use PublicIdTrait;
    use TransactionTrait;

    /** The Config\ImageUpload::$usedFor key of the popup images */
    public const USED_FOR = 'promotion-image';

    /** The longest a promotion may run, from starts_at to ends_at */
    public const MAX_DAYS = 90;

    public const LINE_MAX_LENGTH = 150;
    public const LINK_MAX_LENGTH = 500;

    /** state, for the Client app */
    public const STATE_SCHEDULED = 'S';
    public const STATE_LIVE      = 'L';

    /** The longest the mart's answer is cached, in seconds; shorter when it starts or ends sooner */
    private const CACHE_TTL    = 300;
    private const CACHE_PREFIX = 'business_promotion_';
    private const TRANSLATIONS = 'business_promotion_translation';

    protected $table            = 'business_promotion';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['public_id', 'business_id', 'starts_at', 'ends_at', 'link_url', 'created_by_acc', 'updated_by_acc'];
    protected $useTimestamps    = false; // maintained here and by the database

    /** public_id: CHAR(8), see PublicIdTrait */
    protected int $publicIdLength = 8;
    protected $beforeInsert       = ['fillPublicId'];

    // ---- the mart ----

    /**
     * The business's promotion when it is shown now: within its time, the business open on the mart and on a plan
     * with PlanLimits::PROMOTION. Cached until it starts or ends, at most CACHE_TTL.
     * @param int    $businessId
     * @param string $now UTC, Y-m-d H:i:s
     * @return array|null {public_id, starts_at, ends_at, link_url, languages: {code: {line_text, image_path}}}
     */
    public function shownOn(int $businessId, string $now): ?array
    {
        $key = self::CACHE_PREFIX . $businessId;
        $hit = cache()->get($key);
        if (is_array($hit) && array_key_exists('promotion', $hit) && ($hit['until'] ?? '') > $now) {
            return $hit['promotion'];
        }

        $promotion = $this->currentOf($businessId, $now);
        $ttl       = self::CACHE_TTL;
        if ($promotion !== null) {
            // cached no longer than until it starts, or until it ends
            $change = $promotion['starts_at'] > $now ? $promotion['starts_at'] : $promotion['ends_at'];
            $ttl    = max(1, min(self::CACHE_TTL, strtotime($change . ' UTC') - strtotime($now . ' UTC')));
            if ($promotion['starts_at'] > $now || ! $this->mayShow($businessId)) {
                $promotion = null;
            }
        }
        unset($promotion['id'], $promotion['business_id'], $promotion['created_by_acc'], $promotion['updated_by_acc'], $promotion['created_at'], $promotion['updated_at']);
        $until = gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + $ttl);
        cache()->save($key, ['promotion' => $promotion === [] ? null : $promotion, 'until' => $until], $ttl);

        return $promotion === [] ? null : $promotion;
    }

    /**
     * The line and the image of a promotion in a language: each its own, else the default language's, else any
     * language's (the business may have changed its languages since)
     * @param array  $promotion From shownOn() or currentOf()
     * @param string $language
     * @param string $default   The business's default language
     * @return array{line: string|null, image_url: string|null}
     */
    public static function inLanguage(array $promotion, string $language, string $default): array
    {
        $languages = $promotion['languages'];
        $pick      = static function (string $column) use ($languages, $language, $default): ?string {
            foreach ([$language, $default] as $code) {
                if (($languages[$code][$column] ?? null) !== null) {
                    return $languages[$code][$column];
                }
            }
            foreach ($languages as $texts) {
                if ($texts[$column] !== null) {
                    return $texts[$column];
                }
            }

            return null;
        };

        return ['line' => $pick('line_text'), 'image_url' => $pick('image_path')];
    }

    /** Whether the business may show a promotion on the mart now: open there, on a plan that has it */
    private function mayShow(int $businessId): bool
    {
        $business = $this->db->table('business_master')->select('is_business_open')->where('id', $businessId)->get()->getRowArray();
        if ($business === null || $business['is_business_open'] !== BusinessMasterModel::OPEN) {
            return false;
        }

        return self::planAllows(model(SubscriptionMasterModel::class)->planOfBusiness($businessId)['plan_code']);
    }

    /** Whether a plan has PlanLimits::PROMOTION */
    public static function planAllows(string $planCode): bool
    {
        return (bool) config(PlanLimits::class)->limitOf($planCode, PlanLimits::PROMOTION);
    }

    /** Makes the mart's cached answer for the business stale */
    public function forget(int $businessId): void
    {
        cache()->delete(self::CACHE_PREFIX . $businessId);
    }

    // ---- the Client app ----

    /**
     * The business's promotion, scheduled or live, with its texts and images; one that has ended is deleted here
     * @param int    $businessId
     * @param string $now UTC
     * @return array|null The business_promotion row with languages: {code: {line_text, image_path}}
     */
    public function currentOf(int $businessId, string $now): ?array
    {
        $row = $this->db->table($this->table)->where('business_id', $businessId)->get()->getRowArray();
        if ($row === null) {
            return null;
        }
        if ($row['ends_at'] <= $now) {
            $this->deletePromotion($row, null, 'Deleted the ended promotion ' . $row['public_id']);

            return null;
        }

        return $row + ['languages' => $this->languagesOf((int) $row['id'])];
    }

    /**
     * @param array  $promotion From currentOf()
     * @param string $now UTC
     * @return string STATE_*
     */
    public static function stateOf(array $promotion, string $now): string
    {
        return $promotion['starts_at'] > $now ? self::STATE_SCHEDULED : self::STATE_LIVE;
    }

    /**
     * Start a promotion; $previous, the one the business has, is deleted with its images first
     * @param int                   $businessId
     * @param array|null            $previous From currentOf()
     * @param array                 $fields   starts_at, ends_at, link_url
     * @param array<string, string> $lines    language_code => line
     * @param int                   $actorId
     * @return string public_id
     */
    public function start(int $businessId, ?array $previous, array $fields, array $lines, int $actorId): string
    {
        $log      = new ActivityLog();
        $publicId = $this->withPublicId(fn (string $publicId) => $this->inTransaction(function () use ($businessId, $previous, $fields, $lines, $actorId, $log, $publicId): string {
            if ($previous !== null) {
                $this->deleteRows($previous, $actorId, 'Replaced promotion ' . $previous['public_id'], $log);
            }
            $row = ['public_id' => $publicId, 'business_id' => $businessId] + $fields + ['created_by_acc' => $actorId, 'updated_by_acc' => $actorId];
            $this->db->table($this->table)->insert($row);
            $id = (int) $this->db->insertID();
            $log->inserted($actorId, 'Started promotion ' . $publicId, $this->table, $id, $row);
            $this->writeLines($id, $publicId, [], $lines, $actorId, $log);

            return $publicId;
        }));
        if ($previous !== null) {
            self::deleteFiles($previous['languages']);
        }
        $this->forget($businessId);

        return $publicId;
    }

    /**
     * Change the business's promotion: its times, link and lines; the images stay
     * @param array                 $promotion From currentOf()
     * @param array                 $fields    starts_at, ends_at, link_url
     * @param array<string, string> $lines     language_code => line; the languages it leaves out have no line
     * @param int                   $actorId
     * @return void
     */
    public function edit(array $promotion, array $fields, array $lines, int $actorId): void
    {
        $log = new ActivityLog();
        $this->inTransaction(function () use ($promotion, $fields, $lines, $actorId, $log) {
            $id      = (int) $promotion['id'];
            $changes = ActivityLog::changes($promotion, $fields);
            $lineSet = $this->writeLines($id, $promotion['public_id'], $promotion['languages'], $lines, $actorId, $log);
            if ($changes !== [] || $lineSet) {
                $changes += ['updated_by_acc' => $actorId, 'updated_at' => gmdate('Y-m-d H:i:s')];
                $this->db->table($this->table)->where('id', $id)->update($changes);
                $log->updated($actorId, 'Changed promotion ' . $promotion['public_id'], $this->table, $id, $promotion, $changes);
            }

            return true;
        });
        $this->forget((int) $promotion['business_id']);
    }

    /**
     * Set the popup image of a language (null to take it off); $place puts the file in place, or deletes it, inside
     * the transaction, so the row and the file never disagree when it fails
     * @param array       $promotion From currentOf()
     * @param string      $language
     * @param string|null $url
     * @param int         $actorId
     * @param callable    $place     Throws when the file could not be put in place
     * @return string|null The URL of the image it had
     */
    public function setImage(array $promotion, string $language, ?string $url, int $actorId, callable $place): ?string
    {
        $old = $promotion['languages'][$language]['image_path'] ?? null;
        $this->inTransaction(function () use ($promotion, $language, $url, $actorId, $place) {
            $log  = new ActivityLog();
            $id   = (int) $promotion['id'];
            $what = 'promotion ' . $promotion['public_id'];
            $row  = $this->db->table(self::TRANSLATIONS)->where(['promotion_id' => $id, 'language_code' => $language])->get()->getRowArray();
            if ($row === null) {
                $new = ['promotion_id' => $id, 'language_code' => $language, 'line_text' => null, 'image_path' => $url];
                $this->db->table(self::TRANSLATIONS)->insert($new);
                $log->inserted($actorId, 'Added the ' . $language . ' image of ' . $what, self::TRANSLATIONS, (int) $this->db->insertID(), $new);
            } elseif ($url === null && $row['line_text'] === null) {
                $this->db->table(self::TRANSLATIONS)->where('id', $row['id'])->delete();
                $log->deleted($actorId, 'Removed the ' . $language . ' image of ' . $what, self::TRANSLATIONS, (int) $row['id'], $row);
            } else {
                $this->db->table(self::TRANSLATIONS)->where('id', $row['id'])->update(['image_path' => $url, 'updated_at' => gmdate('Y-m-d H:i:s')]);
                $log->updated($actorId, ($url === null ? 'Removed' : 'Changed') . ' the ' . $language . ' image of ' . $what, self::TRANSLATIONS, (int) $row['id'], $row, ['image_path' => $url]);
            }
            $this->db->table($this->table)->where('id', $id)->update(['updated_by_acc' => $actorId, 'updated_at' => gmdate('Y-m-d H:i:s')]);
            $place();

            return true;
        });
        $this->forget((int) $promotion['business_id']);

        return $old;
    }

    /**
     * Delete a promotion with its texts and its image files
     * @param array    $promotion business_promotion row
     * @param int|null $actorId   null when it ended by itself
     * @param string   $summary   For log_activity
     * @return void
     */
    public function deletePromotion(array $promotion, ?int $actorId, string $summary): void
    {
        $languages = $promotion['languages'] ?? $this->languagesOf((int) $promotion['id']);
        $this->inTransaction(function () use ($promotion, $actorId, $summary) {
            $this->deleteRows($promotion, $actorId, $summary, new ActivityLog());

            return true;
        });
        self::deleteFiles($languages);
        $this->forget((int) $promotion['business_id']);
    }

    /**
     * Delete every promotion that has ended, with its images, for promotions:cleanup
     * @param string $now UTC
     * @return int How many
     */
    public function deleteEnded(string $now): int
    {
        $rows = $this->db->table($this->table)->where('ends_at <=', $now)->get()->getResultArray();
        foreach ($rows as $row) {
            $this->deletePromotion($row, null, 'Deleted the ended promotion ' . $row['public_id']);
        }

        return count($rows);
    }

    /**
     * The file of a promotion-image URL, or null when it is not one
     * @param string|null $url
     * @return string|null
     */
    public static function fileOf(?string $url): ?string
    {
        $prefix = base_url('image/' . self::USED_FOR . '/');
        if ($url === null || ! str_starts_with($url, $prefix) || ! str_ends_with($url, '.webp')) {
            return null;
        }
        $name = substr($url, strlen($prefix), -strlen('.webp'));

        return preg_match(Images::NAME_PATTERN, $name) ? UploadedImage::folderOf(self::USED_FOR) . $name . '.webp' : null;
    }

    /**
     * @param int $promotionId
     * @return array<string, array{line_text: string|null, image_path: string|null}> language_code => texts
     */
    private function languagesOf(int $promotionId): array
    {
        $rows = $this->db->table(self::TRANSLATIONS)->select('language_code, line_text, image_path')
            ->where('promotion_id', $promotionId)->orderBy('language_code')->get()->getResultArray();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['language_code']] = ['line_text' => $row['line_text'], 'image_path' => $row['image_path']];
        }

        return $out;
    }

    /**
     * Write the lines of a promotion that differ from $stored; a language left with neither a line nor an image is
     * deleted
     * @param int    $id
     * @param string $publicId
     * @param array  $stored  From languagesOf()
     * @param array<string, string> $lines language_code => line
     * @param int    $actorId
     * @param ActivityLog $log
     * @return bool Whether anything changed
     */
    private function writeLines(int $id, string $publicId, array $stored, array $lines, int $actorId, ActivityLog $log): bool
    {
        $changed = false;
        $what    = 'promotion ' . $publicId;
        foreach (array_unique(array_merge(array_keys($stored), array_keys($lines))) as $language) {
            $line = $lines[$language] ?? null;
            if (! isset($stored[$language])) {
                $row = ['promotion_id' => $id, 'language_code' => $language, 'line_text' => $line, 'image_path' => null];
                $this->db->table(self::TRANSLATIONS)->insert($row);
                $log->inserted($actorId, 'Added the ' . $language . ' line of ' . $what, self::TRANSLATIONS, (int) $this->db->insertID(), $row);
                $changed = true;

                continue;
            }
            if ($stored[$language]['line_text'] === $line) {
                continue;
            }
            $old = $this->db->table(self::TRANSLATIONS)->where(['promotion_id' => $id, 'language_code' => $language])->get()->getRowArray();
            if ($line === null && $old['image_path'] === null) {
                $this->db->table(self::TRANSLATIONS)->where('id', $old['id'])->delete();
                $log->deleted($actorId, 'Removed the ' . $language . ' line of ' . $what, self::TRANSLATIONS, (int) $old['id'], $old);
            } else {
                $this->db->table(self::TRANSLATIONS)->where('id', $old['id'])->update(['line_text' => $line, 'updated_at' => gmdate('Y-m-d H:i:s')]);
                $log->updated($actorId, 'Changed the ' . $language . ' line of ' . $what, self::TRANSLATIONS, (int) $old['id'], $old, ['line_text' => $line]);
            }
            $changed = true;
        }

        return $changed;
    }

    /** Delete a promotion's rows, inside the caller's transaction */
    private function deleteRows(array $promotion, ?int $actorId, string $summary, ActivityLog $log): void
    {
        $row = array_diff_key($promotion, ['languages' => true]);
        $this->db->table(self::TRANSLATIONS)->where('promotion_id', $row['id'])->delete();
        $this->db->table($this->table)->where('id', $row['id'])->delete();
        $log->deleted($actorId, $summary, $this->table, (int) $row['id'], $row);
    }

    /**
     * Delete the image files of some languages; one that will not go is only logged, as its row is gone already
     * @param array $languages From languagesOf()
     * @return void
     */
    private static function deleteFiles(array $languages): void
    {
        foreach ($languages as $texts) {
            $path = self::fileOf($texts['image_path'] ?? null);
            if ($path !== null && is_file($path) && ! @unlink($path)) {
                log_message('error', 'A promotion image could not be deleted: {path}', ['path' => $path]);
            }
        }
    }
}

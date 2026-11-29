<?php

namespace App\Models;

use App\Libraries\ActivityLog;
use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use Throwable;

/**
 * Model for the business_internal_notes table: the Otternova staff's own notes about a business (see the
 * AddBusinessInternalNotes migration), through App\Controllers\BusinessNoteAdmin. Any staff member reads and adds them;
 * only the staff member who wrote a note changes it. Adding and changing go to log_activity, with the message before
 * and after, so an edited note's earlier words are kept.
 */
class BusinessInternalNoteModel extends Model
{
    use PublicIdTrait;
    use TransactionTrait;

    protected $table            = 'business_internal_notes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [];

    /** public_id: CHAR(12), see PublicIdTrait */
    protected int $publicIdLength = 12;

    // created_at is maintained by the database, updated_at only on an edit
    protected $useTimestamps = false;

    /**
     * Every note of a business, newest first, with who wrote and last changed it; is_mine tells whether $viewerId wrote it
     * @param int $businessId
     * @param int $viewerId auth_master.id of the staff member reading them
     * @param int $limit
     * @return list<array{public_id: string, note_message: string, created_by_name: string|null, created_at: string, updated_by_name: string|null, updated_at: string|null, is_mine: bool}>
     */
    public function listOf(int $businessId, int $viewerId, int $limit = 500): array
    {
        $rows = $this->db->table($this->table . ' n')
            ->select('n.public_id, n.note_message, n.created_by, c.full_name AS created_by_name, n.created_at, u.full_name AS updated_by_name, n.updated_at')
            ->join('auth_master c', 'c.id = n.created_by', 'left')
            ->join('auth_master u', 'u.id = n.updated_by', 'left')
            ->where('n.business_id', $businessId)
            ->orderBy('n.id', 'DESC')
            ->limit($limit)
            ->get()->getResultArray();

        return array_map(static function (array $row) use ($viewerId): array {
            $row['is_mine'] = $row['created_by'] !== null && (int) $row['created_by'] === $viewerId;
            unset($row['created_by']);

            return $row;
        }, $rows);
    }

    /**
     * A note by its public_id
     * @param mixed $publicId From the request
     * @return array|null
     */
    public function findByPublicId(mixed $publicId): ?array
    {
        if (! is_string($publicId) || ! preg_match('/^[0-9A-Za-z_-]{' . $this->publicIdLength . '}$/', $publicId)) {
            return null;
        }

        return $this->db->table($this->table)->where('public_id', $publicId)->get()->getRowArray();
    }

    /**
     * Add a note to a business; logged
     * @param int    $businessId
     * @param string $message
     * @param int    $actorId auth_master.id of the staff member
     * @return string Its public_id
     * @throws Throwable When the write fails; nothing is written then
     */
    public function add(int $businessId, string $message, int $actorId): string
    {
        $log = new ActivityLog();

        return $this->inTransaction(function () use ($businessId, $message, $actorId, $log): string {
            $row = ['public_id' => $this->newPublicId(), 'business_id' => $businessId, 'note_message' => $message, 'created_by' => $actorId];
            $this->db->table($this->table)->insert($row);
            $id = (int) $this->db->insertID();
            $log->inserted($actorId, 'Added internal note ' . $row['public_id'] . ' to business ' . $businessId, $this->table, $id, $row);

            return $row['public_id'];
        });
    }

    /**
     * Change a note's message; logged with the message before and after. Nothing when it is the same
     * @param array  $note    findByPublicId(); the caller checks the actor wrote it
     * @param string $message
     * @param int    $actorId
     * @return void
     * @throws Throwable When the write fails; nothing is written then
     */
    public function edit(array $note, string $message, int $actorId): void
    {
        $log = new ActivityLog();
        $this->inTransaction(function () use ($note, $message, $actorId, $log): bool {
            $changes = ActivityLog::changes($note, ['note_message' => $message]);
            if ($changes === []) {
                return true;
            }
            $changes += ['updated_by' => $actorId, 'updated_at' => Time::now('UTC')->toDateTimeString()];
            $this->db->table($this->table)->where('id', $note['id'])->update($changes);
            $log->updated($actorId, 'Edited internal note ' . $note['public_id'], $this->table, (int) $note['id'], $note, $changes);

            return true;
        });
    }
}

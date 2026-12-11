<?php

namespace App\Models;

use App\Libraries\ActivityLog;
use CodeIgniter\Model;

/**
 * Model for the notify_me table: visitors who asked to be emailed about something, such as the launch
 */
class NotifyMeModel extends Model
{
    use TransactionTrait;

    protected $table          = 'notify_me';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $protectFields  = true;
    protected $allowedFields  = ['email_address', 'purpose', 'locale', 'is_notified'];

    // created_at is maintained by the database
    protected $useTimestamps = false;

    /**
     * Register an email address for a purpose, logged to log_activity in the same transaction.
     * An address already registered for it is left as it is.
     * @param array $row email_address, purpose and locale, already validated by App\Controllers\NotifyMe
     * @return bool Whether it was added: false when it was there already
     */
    public function register(array $row): bool
    {
        $log = new ActivityLog();

        return $this->inTransaction(function () use ($row, $log) {
            // the unique key decides, so two requests at once cannot add the same address twice
            $this->db->table($this->table)->ignore(true)->insert($row);
            if ($this->db->affectedRows() < 1) {
                return false;
            }
            $log->inserted(null, 'Registered ' . $row['email_address'] . ' to be notified of ' . $row['purpose'],
                $this->table, (int) $this->db->insertID(), $row);

            return true;
        });
    }

    /**
     * One page of the registrations for the Admin app, newest first
     * @param int         $start
     * @param int         $length
     * @param string|null $purpose  Only this purpose
     * @param string|null $notified Only those already notified (Y) or still to be (N)
     * @param string      $search   Matched within the email address
     * @return array{records_total: int, records_filtered: int, rows: list<array>}
     */
    public function listForStaff(int $start, int $length, ?string $purpose, ?string $notified, string $search): array
    {
        $builder = $this->db->table($this->table)->select('id, email_address, purpose, locale, is_notified, created_at');
        if ($purpose !== null) {
            $builder->where('purpose', $purpose);
        }
        if ($notified !== null) {
            $builder->where('is_notified', $notified);
        }
        $total = $builder->countAllResults(false);
        if ($search !== '') {
            $char = $this->db->likeEscapeChar;
            $term = str_replace([$char, '%', '_'], [$char . $char, $char . '%', $char . '_'], $search);
            $builder->like('email_address', $term, 'both', null, true);
        }
        $filtered = $search === '' ? $total : $builder->countAllResults(false);
        $rows     = $builder->orderBy('id', 'DESC')->limit($length, $start)->get()->getResultArray();

        return ['records_total' => $total, 'records_filtered' => $filtered, 'rows' => array_map(static fn (array $row): array => [
            'id'            => (int) $row['id'],
            'email_address' => $row['email_address'],
            'purpose'       => $row['purpose'],
            'locale'        => $row['locale'],
            'is_notified'   => $row['is_notified'],
            'created_at'    => $row['created_at'],
        ], $rows)];
    }

    /**
     * Every purpose someone registered for, by name
     * @return list<string>
     */
    public function registeredPurposes(): array
    {
        $rows = $this->db->table($this->table)->distinct()->select('purpose')->orderBy('purpose', 'ASC')->get()->getResultArray();

        return array_column($rows, 'purpose');
    }
}

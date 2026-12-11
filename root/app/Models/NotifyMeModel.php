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
}

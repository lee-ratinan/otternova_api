<?php

namespace App\Models;

use App\Libraries\ActivityLog;
use App\Libraries\FieldEncryption;
use App\Libraries\InitialsAvatar;
use Throwable;

/**
 * auth_master joined to its profile table (staff_master for staff, client_master for clients),
 * for signing in. AuthMasterModel itself is shared with the other apps, so API-only queries live here.
 */
class AuthAccountModel extends AuthMasterModel
{
    use TransactionTrait;

    /** auth_master columns returned to the apps; password_hash and admin_notes are never sent */
    public const ACCOUNT_FIELDS = [
        'id',
        'uid',
        'email_address',
        'telephone_number',
        'full_name',
        'avatar_path',
        'otp_mode',
        'account_status',
        'account_type',
        'password_expiry',
        'created_at',
        'updated_at',
    ];

    /**
     * account_type => profile table and the columns of it returned to the apps, and the columns of tables joined to it
     * (department_code lets the Admin app show the pages of the staff member's department, such as the ledger)
     */
    public const PROFILES = [
        self::TYPE_STAFF  => [
            'table'  => 'staff_master',
            'fields' => ['employee_code', 'job_title', 'employment_status', 'gender', 'date_of_birth', 'status_message'],
            'joins'  => ['otternova_department' => ['on' => 'otternova_department.id = staff_master.department_id', 'fields' => ['department_code']]],
        ],
        self::TYPE_CLIENT => [
            'table'  => 'client_master',
            'fields' => ['display_name', 'status_message', 'status_emoji', 'preferred_language'],
        ],
    ];

    /** auth_master columns of each row of the account list; no id, password_hash or admin_notes */
    public const LIST_FIELDS = [
        'uid',
        'email_address',
        'telephone_number',
        'password_expiry',
        'full_name',
        'otp_mode',
        'account_status',
        'account_type',
    ];

    /** Columns the account list can be ordered by */
    public const LIST_ORDER_FIELDS = [
        'email_address',
        'telephone_number',
        'password_expiry',
        'full_name',
        'otp_mode',
        'account_status',
        'account_type',
    ];

    /** Columns the global search of the account list looks in */
    public const LIST_SEARCH_FIELDS = ['email_address', 'telephone_number', 'full_name'];

    /** Column => the values the account list can be filtered on (exact match) */
    public const LIST_FILTERS = [
        'otp_mode'       => [self::OTP_EMAIL, self::OTP_TELEPHONE, self::OTP_NONE],
        'account_status' => [self::STATUS_ACTIVE, self::STATUS_PENDING, self::STATUS_BLOCKED, self::STATUS_SUSPENDED],
        'account_type'   => [self::TYPE_STAFF, self::TYPE_CLIENT],
    ];

    /**
     * One page of all accounts, for the Admin app's account list.
     * The arguments must already be checked against the LIST_ constants: column names go into the SQL as they are.
     * @param int                       $start   Offset
     * @param int                       $length  Page size
     * @param string                    $search  Matched anywhere in LIST_SEARCH_FIELDS; empty for no search
     * @param array<string, string>     $filters LIST_FILTERS column => value
     * @param list<array{string, string}> $order [column, ASC|DESC] pairs, applied in order
     * @return array{records_total: int, records_filtered: int, rows: list<array>}
     */
    public function listAccounts(int $start, int $length, string $search, array $filters, array $order): array
    {
        $total = $this->db->table($this->table)->countAllResults();

        $builder = $this->db->table($this->table)->select(implode(', ', self::LIST_FIELDS));
        foreach ($filters as $column => $value) {
            $builder->where($column, $value);
        }
        if ($search !== '') {
            // like() binds the term and adds ESCAPE '!', but leaves % and _ in it as wildcards, so escape those here.
            // Not escapeLikeString(): it also doubles quotes, which the binding then does again.
            $char = $this->db->likeEscapeChar;
            $term = str_replace([$char, '%', '_'], [$char . $char, $char . '%', $char . '_'], $search);

            // grouped so the OR of the search ANDs with the filters
            $builder->groupStart();
            foreach (self::LIST_SEARCH_FIELDS as $i => $column) {
                $i === 0 ? $builder->like($column, $term, 'both', null, true) : $builder->orLike($column, $term, 'both', null, true);
            }
            $builder->groupEnd();
        }
        $filtered = $builder->countAllResults(false);

        foreach ($order as [$column, $dir]) {
            $builder->orderBy($column, $dir);
        }
        // a unique last key, so rows with equal values never swap between pages
        $builder->orderBy('id', 'ASC');
        $rows = $builder->limit($length, $start)->get()->getResultArray();

        return ['records_total' => $total, 'records_filtered' => $filtered, 'rows' => $rows];
    }

    /** auth_master columns of the Admin app's account form; id and password_hash never go in or out */
    public const FORM_ACCOUNT_FIELDS = [
        'uid',
        'email_address',
        'telephone_number',
        'password_expiry',
        'full_name',
        'otp_mode',
        'account_status',
        'account_type',
        'admin_notes',
    ];

    /** auth_master form columns that may be NULL */
    public const FORM_ACCOUNT_NULLABLE = ['telephone_number', 'password_expiry', 'admin_notes'];

    /**
     * auth_master columns the account form shows but never writes: the avatar upload sets avatar_path; public_id is
     * set on create, and the Client app names the profile picture after it
     */
    public const FORM_ACCOUNT_READONLY = ['avatar_path', 'public_id'];

    /** /staff/account/update modes: an admin editing any account, or the signed-in staff member editing their own */
    public const MODE_ADMIN_EDIT = 'admin-edit';
    public const MODE_SELF_EDIT  = 'self-edit';

    /**
     * Fields a self-edit never writes (on top of uid, email_address and account_type, which no update changes):
     * auth_master columns, and the profile columns per account_type
     */
    public const SELF_EDIT_LOCKED_ACCOUNT  = ['password_expiry', 'account_status', 'admin_notes'];
    public const SELF_EDIT_LOCKED_PROFILES = [
        self::TYPE_STAFF  => [
            'employee_code', 'job_title', 'department_id', 'manager_staff_id', 'employment_type', 'employment_status',
            'employment_start_date', 'probation_end_date', 'employment_end_date', 'work_country_code',
            'work_email_address', 'work_telephone_number', 'legal_first_name', 'legal_middle_name', 'legal_last_name',
            'national_id_type', 'national_id_number', 'tax_id_number', 'hr_notes',
        ],
        self::TYPE_CLIENT => [
            'legal_first_name', 'legal_middle_name', 'legal_last_name', 'national_id_type', 'national_id_number',
            'internal_notes',
        ],
    ];

    /**
     * The fields a client may change on their own account through /client/account/update; anything else in the
     * request is ignored. email_address and password_expiry are shown but fixed (the password flow sets the expiry).
     */
    public const CLIENT_SELF_EDIT_ACCOUNT = ['full_name', 'telephone_number', 'otp_mode'];
    public const CLIENT_SELF_EDIT_PROFILE = [
        'legal_first_name', 'legal_middle_name', 'legal_last_name', 'display_name', 'status_message', 'status_emoji',
        'gender', 'date_of_birth', 'nationality_code', 'preferred_language', 'bio', 'marketing_opt_in',
    ];

    /** Columns of findForForm() that /client/account never sends to the account holder */
    public const CLIENT_SELF_HIDDEN = ['admin_notes', 'national_id_type', 'national_id_number', 'internal_notes'];

    /**
     * What the owners of a business see of the account of someone linked to it (/client/employee): no id or
     * admin_notes from auth_master, and of client_master only the columns they may change. telephone_number is the
     * account holder's own to set, the rest only the system's.
     */
    public const OWNER_VIEW_ACCOUNT = ['uid', 'email_address', 'telephone_number', 'password_expiry', 'full_name', 'avatar_path',
        'otp_mode', 'account_status', 'account_type'];

    /**
     * The fields the owners of a business may change on the account of someone linked to it, through
     * /client/employee/edit. client_master.internal_notes is not one: it is one row for every business the person
     * works in and for Otternova staff; an owner's notes go to business_client_link.owner_notes, their business's own.
     */
    public const OWNER_EDIT_ACCOUNT = ['full_name', 'account_status'];
    public const OWNER_EDIT_PROFILE = ['legal_first_name', 'legal_middle_name', 'legal_last_name', 'display_name',
        'national_id_type', 'national_id_number'];

    /**
     * account_status => the statuses the owners of a business may move it to: only letting a suspended account back
     * in. They never take an account out: it is the person's in every business they work at, so an owner who wants
     * them out of theirs terminates their business_client_link instead. A blocked account was blocked by OtterNova
     * staff, so only staff unblock it; pending accounts (not activated yet) are not theirs to change either.
     */
    public const OWNER_STATUS_CHANGES = [
        self::STATUS_SUSPENDED => [self::STATUS_ACTIVE],
    ];

    /**
     * What the owners of a business see of the account of someone whose link to it is terminated: who they were, and
     * nothing private. Their account and profile are no longer the business's to see or change.
     */
    public const OWNER_VIEW_TERMINATED = ['uid', 'email_address', 'full_name', 'avatar_path', 'account_type'];

    /**
     * Everyone ever linked to a business, active or terminated, for its owners' list of employees: the account and
     * the link, by name. Only public keys go out (uid). telephone_number is null for a terminated link: it is no
     * longer the business's to see.
     * @param int $businessId
     * @return list<array{uid: string, email_address: string, telephone_number: string|null, full_name: string, account_status: string, client_role: string, client_status: string, start_date: string, termination_date: string|null}>
     */
    public function employeesOf(int $businessId): array
    {
        return $this->db->table('business_client_link l')
            ->select('a.uid, a.email_address, a.full_name, a.account_status, l.client_role, l.client_status, l.start_date, l.termination_date')
            ->select('CASE WHEN l.client_status = ' . $this->db->escape(BusinessClientLinkModel::STATUS_ACTIVE) . ' THEN a.telephone_number END AS telephone_number', false)
            ->join('client_master c', 'c.id = l.client_id')
            ->join($this->table . ' a', 'a.id = c.auth_id')
            ->where('l.business_id', $businessId)
            ->orderBy('a.full_name')
            ->orderBy('a.id')
            ->get()
            ->getResultArray();
    }

    /**
     * The people active in a business, for its colleagues' list of public profiles, by name. Only public keys go
     * out (uid).
     * @param int $businessId
     * @return list<array{uid: string, full_name: string, display_name: string|null, avatar_path: string|null, status_emoji: string|null, status_message: string|null, client_role: string, start_date: string}>
     */
    public function colleaguesOf(int $businessId): array
    {
        return $this->db->table('business_client_link l')
            ->select('a.uid, a.full_name, c.display_name, a.avatar_path, c.status_emoji, c.status_message, l.client_role, l.start_date')
            ->join('client_master c', 'c.id = l.client_id')
            ->join($this->table . ' a', 'a.id = c.auth_id')
            ->where('l.business_id', $businessId)
            ->where('l.client_status', BusinessClientLinkModel::STATUS_ACTIVE)
            ->orderBy('a.full_name')
            ->orderBy('a.id')
            ->get()
            ->getResultArray();
    }

    /**
     * account_type => profile table of the account form: its model (for the validation rules), its columns but
     * id, auth_id and the timestamps, and which of those may be NULL
     */
    public const FORM_PROFILES = [
        self::TYPE_STAFF  => [
            'table'    => 'staff_master',
            'model'    => StaffMasterModel::class,
            'fields'   => [
                'department_id', 'employee_code', 'job_title', 'manager_staff_id', 'employment_type', 'employment_status',
                'employment_start_date', 'probation_end_date', 'employment_end_date', 'work_country_code',
                'work_email_address', 'work_telephone_number', 'legal_first_name', 'legal_middle_name', 'legal_last_name',
                'preferred_name', 'gender', 'date_of_birth', 'nationality_code', 'national_id_type', 'national_id_number',
                'tax_id_number', 'address_line_1', 'address_line_2', 'address_city', 'subdivision_code', 'postal_code',
                'country_code', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_telephone',
                'preferred_language', 'status_message', 'bio', 'hr_notes',
            ],
            'nullable' => [
                'manager_staff_id', 'probation_end_date', 'employment_end_date', 'work_email_address',
                'work_telephone_number', 'legal_middle_name', 'preferred_name', 'gender', 'date_of_birth',
                'nationality_code', 'national_id_type', 'national_id_number', 'tax_id_number', 'address_line_1',
                'address_line_2', 'address_city', 'subdivision_code', 'postal_code', 'country_code',
                'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_telephone',
                'preferred_language', 'status_message', 'bio', 'hr_notes',
            ],
        ],
        self::TYPE_CLIENT => [
            'table'    => 'client_master',
            'model'    => ClientMasterModel::class,
            'fields'   => [
                'legal_first_name', 'legal_middle_name', 'legal_last_name', 'display_name', 'national_id_type',
                'national_id_number', 'status_message', 'status_emoji', 'gender', 'date_of_birth', 'nationality_code',
                'preferred_language', 'bio', 'marketing_opt_in', 'internal_notes',
            ],
            'nullable' => [
                'legal_first_name', 'legal_middle_name', 'legal_last_name', 'display_name', 'national_id_type',
                'national_id_number', 'status_message', 'status_emoji', 'gender', 'date_of_birth', 'nationality_code',
                'preferred_language', 'bio', 'internal_notes',
            ],
        ],
    ];

    /**
     * One account with its profile row, for the account form, with the encrypted profile columns decrypted.
     * Both rows carry their internal id for the caller's own use; strip it before anything goes out.
     * @param string $uid
     * @return array{account: array, profile: array|null}|null Null when no account has this uid; profile is null
     *                                                          when the account has no profile row yet
     */
    public function findForForm(string $uid): ?array
    {
        $account = $this->db->table($this->table)
            ->select(implode(', ', array_merge(['id'], self::FORM_ACCOUNT_FIELDS, self::FORM_ACCOUNT_READONLY)))
            ->where('uid', $uid)
            ->get()
            ->getRowArray();
        if ($account === null) {
            return null;
        }

        $form    = self::FORM_PROFILES[$account['account_type']] ?? null;
        $profile = $form === null ? null : $this->db->table($form['table'])
            ->select(implode(', ', array_merge(['id'], $form['fields'])))
            ->where('auth_id', $account['id'])
            ->get()
            ->getRowArray();

        return ['account' => $account, 'profile' => $profile === null ? null : (new FieldEncryption())->decryptRow($form['table'], $profile)];
    }

    /**
     * Create a staff account and its staff_master row in one transaction, logged to log_activity in it
     * @param array $account Checked auth_master columns, uid and password_hash included
     * @param array $profile Checked staff_master columns, without auth_id
     * @param int   $actorId auth_master.id of the staff member creating it
     * @return void
     * @throws Throwable When a write fails; nothing is written then
     */
    public function createStaffWithProfile(array $account, array $profile, int $actorId): void
    {
        $table     = self::FORM_PROFILES[self::TYPE_STAFF]['table'];
        $log       = new ActivityLog();
        $encrypted = (new FieldEncryption())->encryptRow($table, $profile);
        $this->withPublicId(fn (string $publicId) => $this->inTransaction(function () use ($account, $profile, $encrypted, $actorId, $table, $log, $publicId) {
            $account = ['public_id' => $publicId] + $account;
            $this->db->table($this->table)->insert($account);
            $id = (int) $this->db->insertID();
            $log->inserted($actorId, 'Created account ' . $account['uid'], $this->table, $id, $account);

            $this->db->table($table)->insert($encrypted + ['auth_id' => $id]);
            $log->inserted($actorId, 'Created staff profile of ' . $account['uid'], $table, (int) $this->db->insertID(), $profile + ['auth_id' => $id]);
        }));
    }

    /**
     * Create a signed-up client: a pending (P) auth_master row, its client_master row and its activation link,
     * in one transaction, logged to log_activity in it as done by the new account itself
     * @param array $account   Checked auth_master columns, uid and password_hash included
     * @param array $profile   Checked client_master columns, without auth_id
     * @param int   $expiresAt When the activation link expires, Unix seconds
     * @param callable|null $alsoWrite Called with the new auth_master.id inside the same transaction, for rows that
     *                                 must not exist without the account (its legal_acceptance rows)
     * @return string The token for the activation link
     * @throws Throwable When a write fails (such as the email address being taken meanwhile); nothing is written then
     */
    public function createPendingClient(array $account, array $profile, int $expiresAt, ?callable $alsoWrite = null): string
    {
        $table   = self::FORM_PROFILES[self::TYPE_CLIENT]['table'];
        $log     = new ActivityLog();
        $account = ['account_type' => self::TYPE_CLIENT, 'account_status' => self::STATUS_PENDING] + $account;
        $crypt   = new FieldEncryption();

        return $this->withPublicId(fn (string $publicId) => $this->inTransaction(function () use ($account, $profile, $expiresAt, $alsoWrite, $table, $log, $crypt, $publicId) {
            $account = ['public_id' => $publicId] + $account;
            $this->db->table($this->table)->insert($account);
            $id = (int) $this->db->insertID();
            $log->inserted($id, 'Signed up as client ' . $account['uid'], $this->table, $id, $account);

            $row = $profile + ['auth_id' => $id];
            $this->db->table($table)->insert($crypt->encryptRow($table, $row));
            $log->inserted($id, 'Created client profile of ' . $account['uid'], $table, (int) $this->db->insertID(), $row);
            if ($alsoWrite !== null) {
                $alsoWrite($id);
            }

            return model(AuthActivationModel::class)->insertActivation($id, $expiresAt, $log);
        }));
    }

    /**
     * Update an account and insert or update its profile row in one transaction, logged to log_activity in it.
     * Only the columns whose value changes are written and logged; encrypted columns are compared as plaintext.
     * @param array $record  findForForm(); its account_type picks the profile table
     * @param array $account Checked auth_master columns
     * @param array $profile Checked profile columns
     * @param int   $actorId auth_master.id of the staff member making the change
     * @return void
     * @throws Throwable When a write fails; nothing is written then
     */
    public function updateWithProfile(array $record, array $account, array $profile, int $actorId): void
    {
        $stored = $record['account'];
        $id     = (int) $stored['id'];
        $uid    = $stored['uid'];
        $table  = self::FORM_PROFILES[$stored['account_type']]['table'] ?? null;
        $log    = new ActivityLog();
        $crypt  = new FieldEncryption();
        $this->inTransaction(function () use ($record, $stored, $id, $uid, $table, $account, $profile, $actorId, $log, $crypt) {
            $changes = ActivityLog::changes($stored, $account);
            if ($changes !== []) {
                $this->db->table($this->table)->where('id', $id)->update($changes);
                $log->updated($actorId, 'Updated account ' . $uid, $this->table, $id, $stored, $changes);
            }
            if ($table === null) {
                return;
            }

            $what = ($stored['account_type'] === self::TYPE_STAFF ? 'staff' : 'client') . ' profile of ' . $uid;
            if ($record['profile'] === null) {
                $row = $profile + ['auth_id' => $id];
                $this->db->table($table)->insert($crypt->encryptRow($table, $row));
                $log->inserted($actorId, 'Created ' . $what, $table, (int) $this->db->insertID(), $row);

                return;
            }
            $changes = ActivityLog::changes($record['profile'], $profile);
            if ($changes !== []) {
                $profileId = (int) $record['profile']['id'];
                $this->db->table($table)->where('id', $profileId)->update($crypt->encryptRow($table, $changes));
                $log->updated($actorId, 'Updated ' . $what, $table, $profileId, $record['profile'], $changes);
            }
        });
    }

    /**
     * Delete an account, its profile row and its pending challenges, reset links and activation links in one transaction, logged to
     * log_activity in it. Refused when it is the last active staff account, checked inside the transaction
     * so two staff deleting each other at the same time cannot both succeed.
     * @param array $record  findForForm()
     * @param int   $actorId auth_master.id of the staff member deleting it
     * @return bool False when refused as the last active staff account; nothing is deleted then
     * @throws Throwable When a delete fails; nothing is deleted then
     */
    public function deleteWithProfile(array $record, int $actorId): bool
    {
        $stored = $record['account'];
        $id     = (int) $stored['id'];
        $log    = new ActivityLog();

        return $this->inTransaction(function () use ($record, $stored, $id, $actorId, $log) {
            $isActiveStaff = $this->db->table($this->table)
                ->where('id', $id)
                ->where('account_type', self::TYPE_STAFF)
                ->where('account_status', self::STATUS_ACTIVE)
                ->countAllResults() > 0;
            $otherActiveStaff = $this->db->table($this->table)
                ->where('id !=', $id)
                ->where('account_type', self::TYPE_STAFF)
                ->where('account_status', self::STATUS_ACTIVE)
                ->countAllResults();
            if ($isActiveStaff && $otherActiveStaff === 0) {
                return false;
            }

            // the foreign keys cascade, but delete explicitly so it does not depend on them, and so each is logged
            $table = self::FORM_PROFILES[$stored['account_type']]['table'] ?? null;
            if ($table !== null && $record['profile'] !== null) {
                $this->db->table($table)->where('id', $record['profile']['id'])->delete();
                $log->deleted($actorId, 'Deleted profile of ' . $stored['uid'], $table, (int) $record['profile']['id'], $record['profile']);
            }
            $challenges = $this->db->table('auth_otp_challenge')
                ->select('id, auth_id, account_type, attempts, expires_at')
                ->where('auth_id', $id)
                ->get()
                ->getResultArray();
            foreach ($challenges as $challenge) {
                $this->db->table('auth_otp_challenge')->where('id', $challenge['id'])->delete();
                $log->deleted($actorId, 'Deleted OTP challenge of ' . $stored['uid'], 'auth_otp_challenge', (int) $challenge['id'], $challenge);
            }
            $changes = $this->db->table('auth_password_change')
                ->select('id, auth_id, account_type, attempts, expires_at')
                ->where('auth_id', $id)
                ->get()
                ->getResultArray();
            foreach ($changes as $change) {
                $this->db->table('auth_password_change')->where('id', $change['id'])->delete();
                $log->deleted($actorId, 'Deleted password change challenge of ' . $stored['uid'], 'auth_password_change', (int) $change['id'], $change);
            }
            $resets = $this->db->table('auth_password_reset')
                ->select('id, auth_id, account_type, expires_at')
                ->where('auth_id', $id)
                ->get()
                ->getResultArray();
            foreach ($resets as $reset) {
                $this->db->table('auth_password_reset')->where('id', $reset['id'])->delete();
                $log->deleted($actorId, 'Deleted password reset link of ' . $stored['uid'], 'auth_password_reset', (int) $reset['id'], $reset);
            }
            $activations = $this->db->table('auth_activation')
                ->select('id, auth_id, expires_at')
                ->where('auth_id', $id)
                ->get()
                ->getResultArray();
            foreach ($activations as $activation) {
                $this->db->table('auth_activation')->where('id', $activation['id'])->delete();
                $log->deleted($actorId, 'Deleted activation link of ' . $stored['uid'], 'auth_activation', (int) $activation['id'], $activation);
            }
            $this->db->table($this->table)->where('id', $id)->delete();
            $log->deleted($actorId, 'Deleted account ' . $stored['uid'], $this->table, $id, $stored);

            return true;
        });
    }

    /**
     * Set the signed-in account's own new password and its expiry in one transaction, logged to log_activity in it
     * @param int    $id             auth_master.id, also the actor
     * @param string $passwordHash
     * @param string $passwordExpiry Y-m-d
     * @param string $keepJti        The jti of the session making the change: it stays signed in, every older one is signed out
     * @return void
     * @throws Throwable When a write fails; nothing is written then
     */
    public function changePassword(int $id, string $passwordHash, string $passwordExpiry, string $keepJti): void
    {
        $log = new ActivityLog();
        $this->inTransaction(function () use ($id, $passwordHash, $passwordExpiry, $keepJti, $log) {
            $old = $this->db->table($this->table)->select('password_hash, password_expiry')->where('id', $id)->get()->getRowArray();
            $new = ['password_hash' => $passwordHash, 'password_expiry' => $passwordExpiry];
            $this->db->table($this->table)->where('id', $id)->update(['password_changed_at' => time(), 'password_changed_jti' => $keepJti]);
            $this->db->table($this->table)->where('id', $id)->update($new);
            // password_hash shows only as changed, never its value
            $log->updated($id, 'Changed own password', $this->table, $id, $old ?? [], $new);
        });
    }

    /**
     * Find an account to sign in, password_hash included
     * @param string $email
     * @param string $accountType S or C; an account of the other type, or one without its profile row, is not found
     * @return array|null
     */
    public function findForLogin(string $email, string $accountType): ?array
    {
        return $this->findAccount('email_address', $email, $accountType, true);
    }

    /**
     * Find an account to change its expired password, password_hash included
     * @param int    $id
     * @param string $accountType
     * @return array|null
     */
    public function findForPasswordChange(int $id, string $accountType): ?array
    {
        return $this->findAccount('id', $id, $accountType, true);
    }

    /**
     * @param int    $id
     * @param string $accountType
     * @return array|null
     */
    public function findForSessionById(int $id, string $accountType): ?array
    {
        return $this->findAccount('id', $id, $accountType);
    }

    /**
     * @param string $uid
     * @param string $accountType
     * @return array|null
     */
    public function findForSessionByUid(string $uid, string $accountType): ?array
    {
        return $this->findAccount('uid', $uid, $accountType, extraFields: ['password_changed_at', 'password_changed_jti']);
    }

    /**
     * The account's preferred_language from its profile row (a BCP 47 tag, not necessarily a supported locale)
     * @param int    $id          auth_master.id
     * @param string $accountType
     * @return string|null null when not set, or the account has no profile row
     */
    public function preferredLanguage(int $id, string $accountType): ?string
    {
        $table = self::PROFILES[$accountType]['table'] ?? null;
        if ($table === null) {
            return null;
        }
        $language = $this->db->table($table)->select('preferred_language')->where('auth_id', $id)->get()->getRowArray()['preferred_language'] ?? null;

        return is_string($language) && trim($language) !== '' ? trim($language) : null;
    }

    /**
     * The user object of the signed-in response; an empty avatar_path becomes the initials avatar of full_name
     * @param array $account A row from one of the find methods above
     * @return array
     */
    public static function toUserPayload(array $account): array
    {
        $profile = self::PROFILES[$account['account_type']];
        $fields  = array_merge(self::ACCOUNT_FIELDS, $profile['fields'], ...array_values(array_column($profile['joins'] ?? [], 'fields')));
        $user   = array_intersect_key($account, array_flip($fields));
        $user['id'] = (int) $user['id'];
        if ($user['avatar_path'] === null || $user['avatar_path'] === '') {
            $user['avatar_path'] = InitialsAvatar::urlFor($user['full_name']);
        }

        return $user;
    }

    /**
     * @param string     $column       auth_master column to match
     * @param int|string $value
     * @param string     $accountType
     * @param bool       $withPassword
     * @param string[]   $extraFields  More auth_master columns to select, kept out of toUserPayload()
     * @return array|null
     */
    private function findAccount(string $column, int|string $value, string $accountType, bool $withPassword = false, array $extraFields = []): ?array
    {
        $profile = self::PROFILES[$accountType] ?? null;
        if ($profile === null) {
            return null;
        }

        $select = array_map(static fn ($field) => 'auth_master.' . $field, self::ACCOUNT_FIELDS);
        if ($withPassword) {
            $select[] = 'auth_master.password_hash';
        }
        foreach ($extraFields as $field) {
            $select[] = 'auth_master.' . $field;
        }
        foreach ($profile['fields'] as $field) {
            $select[] = $profile['table'] . '.' . $field;
        }
        foreach ($profile['joins'] ?? [] as $table => $join) {
            foreach ($join['fields'] as $field) {
                $select[] = $table . '.' . $field;
            }
        }

        $builder = $this->select(implode(', ', $select))
            ->join($profile['table'], $profile['table'] . '.auth_id = auth_master.id', 'inner');
        foreach ($profile['joins'] ?? [] as $table => $join) {
            $builder->join($table, $join['on'], 'left');
        }

        return $builder
            ->where('auth_master.' . $column, $value)
            ->where('auth_master.account_type', $accountType)
            ->first();
    }
}

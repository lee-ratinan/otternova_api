<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * A WHERE condition that matches an email address column whatever its case, and still uses the column's index.
 * On MySQL the column's collation (utf8mb4_general_ci) already ignores case, so a plain = does; LOWER(column) would
 * make MySQL read every row instead. Other drivers (SQLite in the tests) compare case-sensitively, so there the
 * column is lowered.
 */
final class EmailMatch
{
    /**
     * @param BaseConnection $db
     * @param string         $column such as email_address or a.email_address
     * @param string         $email
     * @return string For ->where($condition, null, false)
     */
    public static function condition(BaseConnection $db, string $column, string $email): string
    {
        return $db->DBDriver === 'MySQLi'
            ? $column . ' = ' . $db->escape($email)
            : 'LOWER(' . $column . ') = ' . $db->escape(mb_strtolower($email));
    }
}

<?php

namespace App\Commands;

use App\Libraries\LedgerPosting;
use App\Libraries\SubscriptionBilling;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * php spark billing:run — the scheduled work of the subscriptions (see SubscriptionBilling::runSchedule()): voids
 * unpaid first invoices, ends cancellations at the period end, makes renewal invoices, suspends what is unpaid after
 * the grace days and expires what has been suspended too long, then posts the billing to the ledger (see
 * LedgerPosting). Safe to run again at any time; run it every hour:
 *   0 * * * * cd /path/to/root && php spark billing:run
 * It writes its own log, writable/logs/billing-run.log (see WritesJobLog), so the cron line needs no ">> file".
 */
class BillingRun extends BaseCommand
{
    use WritesJobLog;

    protected $jobLog      = 'billing-run.log';
    protected $group       = 'Billing';
    protected $name        = 'billing:run';
    protected $description = 'Renews, suspends, expires and voids subscriptions and invoices that are due.';
    protected $usage       = 'billing:run';

    /**
     * @param array $params
     * @return int EXIT_SUCCESS, or EXIT_ERROR when the run or one of its subscriptions failed
     */
    public function run(array $params)
    {
        try {
            $counts = (new SubscriptionBilling())->runSchedule();
        } catch (Throwable $e) {
            log_message('error', 'billing:run: {message}', ['message' => $e->getMessage()]);
            $this->fail('billing:run failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        // the ledger is posted apart: a failure there never fails the billing
        try {
            $posting = (new LedgerPosting(db_connect()))->sync();
            $counts += ['ledger_posted' => $posting['posted'], 'ledger_waiting' => $posting['waiting']];
            $counts['failed'] += $posting['failed'];
        } catch (Throwable $e) {
            log_message('error', 'billing:run ledger posting: {message}', ['message' => $e->getMessage()]);
            $this->fail('billing:run ledger posting failed: ' . $e->getMessage());
        }

        $summary = [];
        foreach ($counts as $name => $count) {
            $summary[] = $name . ' ' . $count;
        }
        $this->say('billing:run ' . implode(', ', $summary));

        return $counts['failed'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }
}

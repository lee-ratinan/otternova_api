<?php

namespace App\Commands;

use App\Libraries\SubscriptionBilling;
use App\Models\SalesOrderModel;
use CodeIgniter\CLI\BaseCommand;
use Throwable;

/**
 * php spark orders:expire-unpaid — cancels the mart orders paid ahead (bank transfer, PromptPay) that are still unpaid
 * a day after they were placed with no payment reported, so their stock, slots and seats come free again
 * (SalesOrderModel::expireUnpaidMartOrders(), Config\Mart::$unpaidOrderExpiry). Without it, fake orders could hold a
 * shop's stock and calendar forever. Safe to run again at any time; run it every 15 minutes:
 *   0,15,30,45 * * * * cd /path/to/root && php spark orders:expire-unpaid
 * It writes its own log, writable/logs/orders-expire-unpaid.log (see WritesJobLog).
 */
class ExpireUnpaidOrders extends BaseCommand
{
    use WritesJobLog;

    protected $jobLog      = 'orders-expire-unpaid.log';
    protected $group       = 'Mart';
    protected $name        = 'orders:expire-unpaid';
    protected $description = 'Cancels the mart orders paid ahead that were not paid in time.';
    protected $usage       = 'orders:expire-unpaid';

    /**
     * @param array $params
     * @return int EXIT_SUCCESS, or EXIT_ERROR when it failed
     */
    public function run(array $params)
    {
        try {
            $businesses = model(SalesOrderModel::class)->expireUnpaidMartOrders(SubscriptionBilling::now());
            foreach (array_unique($businesses) as $businessId) {
                service('martCache')->forget($businessId);
            }
        } catch (Throwable $e) {
            log_message('error', 'orders:expire-unpaid: {message}', ['message' => $e->getMessage()]);
            $this->fail('orders:expire-unpaid failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        $this->say('orders:expire-unpaid cancelled ' . count($businesses));

        return EXIT_SUCCESS;
    }
}

<?php

namespace App\Commands;

use App\Libraries\SubscriptionBilling;
use App\Models\BusinessPromotionModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * php spark promotions:cleanup — deletes the businesses' promotions that have ended, with their texts and images, so
 * none of them can be used again. The mart and the Client app already ignore (and delete) an ended one when they come
 * to it; this clears the rest. Safe to run again at any time; run it every hour:
 *   5 * * * * cd /path/to/root && php spark promotions:cleanup >> writable/logs/promotions-cleanup.log 2>&1
 */
class PromotionCleanup extends BaseCommand
{
    protected $group       = 'Mart';
    protected $name        = 'promotions:cleanup';
    protected $description = 'Deletes the business promotions that have ended, with their images.';
    protected $usage       = 'promotions:cleanup';

    /**
     * @param array $params
     * @return int EXIT_SUCCESS, or EXIT_ERROR when it failed
     */
    public function run(array $params)
    {
        $now = SubscriptionBilling::now();
        try {
            $count = model(BusinessPromotionModel::class)->deleteEnded($now);
        } catch (Throwable $e) {
            log_message('error', 'promotions:cleanup: {message}', ['message' => $e->getMessage()]);
            CLI::error('promotions:cleanup failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        CLI::write($now . ' UTC promotions:cleanup deleted ' . $count . ' ended');

        return EXIT_SUCCESS;
    }
}

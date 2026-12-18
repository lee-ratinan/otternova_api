<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Models\ArtifactMasterModel;
use App\Models\BusinessClientLinkModel;
use App\Models\BusinessCustomerModel;
use App\Models\ClientMasterModel;
use App\Models\SalesOrderModel;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * The search box at the top of every page of the Client app: one call for the orders, customers, products and
 * services and people of a business that match a query, behind the jwt:C filter. Any active client of the business
 * may search (ManagedBusinessTrait::ALL_ROLES), across all of its stores; products and services and people are
 * searched for its owners and managers only, as v1/client/artifacts and v1/client/staff are theirs alone.
 * Orders and customers are matched as v1/client/orders and v1/client/customers match them; the rows carry only what
 * a result needs, nothing private.
 */
class Search extends BaseController
{
    use ManagedBusinessTrait;

    /** the types, in the order they are answered in */
    public const TYPES = ['orders', 'customers', 'artifacts', 'staff'];

    /** the types for owners and managers only */
    private const MANAGERS_ONLY = ['artifacts', 'staff'];

    /** shortest query searched, in characters */
    public const MIN_LENGTH = 2;

    /** longest query, in characters; more is cut off */
    public const MAX_LENGTH = 100;

    /** rows of each type when length is left out, and the most it may be */
    public const DEFAULT_LENGTH = 5;
    public const MAX_ROWS       = 25;

    /**
     * POST /client/search { business_slug, query, types, start, length, archived }
     * { query, types: { <type>: { total, rows } } } for each type searched: types (a list of TYPES; all when left
     * out) less those the client's role may not search. start (0) and length (DEFAULT_LENGTH, at most MAX_ROWS)
     * apply to each type. archived true: discontinued products and services and terminated people too.
     * Rows: orders { public_id, order_number, created_at, customer_name, email_address, telephone_number,
     * currency_code, total_amount, order_status, financial_status, cancelled_at, no_show_at }, customers { public_id,
     * customer_name, email_address, telephone_number, order_count, last_order_at }, artifacts { public_id,
     * artifact_name, artifact_type, artifact_status, price_active_lowest }, staff { uid, full_name, client_role,
     * client_status }.
     * @return ResponseInterface
     */
    public function search(): ResponseInterface
    {
        $endpoint = 'v1/client/search';
        $input    = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('Search.invalidRequest'), 422);
        }
        $query = is_string($input['query'] ?? null) ? mb_substr(trim($input['query']), 0, self::MAX_LENGTH) : '';
        if (mb_strlen($query) < self::MIN_LENGTH) {
            return ApiResponse::error(lang('Search.queryTooShort', [self::MIN_LENGTH]), 422);
        }
        $asked = $input['types'] ?? self::TYPES;
        if (! is_array($asked) || ! array_is_list($asked)) {
            return ApiResponse::error(lang('Search.invalidRequest'), 422);
        }
        [$business, $error] = $this->managedBusinessBySlug($input, $endpoint, 'Search', self::ALL_ROLES);
        if ($error !== null) {
            return $error;
        }
        $start    = filter_var($input['start'] ?? null, FILTER_VALIDATE_INT);
        $length   = filter_var($input['length'] ?? null, FILTER_VALIDATE_INT);
        $start    = $start === false ? 0 : max(0, $start);
        $length   = $length === false ? self::DEFAULT_LENGTH : min(self::MAX_ROWS, max(1, $length));
        $archived = in_array($input['archived'] ?? null, [true, 1, '1', 'Y', 'y', 'true'], true);
        $id       = (int) $business['id'];

        try {
            $client   = model(ClientMasterModel::class)->findByAuthId($this->actorId());
            $role     = $client === null ? null : model(BusinessClientLinkModel::class)->activeRole($id, (int) $client['id']);
            $managing = in_array($role, [BusinessClientLinkModel::ROLE_OWNER, BusinessClientLinkModel::ROLE_MANAGER], true);
            $types    = array_values(array_filter(self::TYPES, static fn (string $type): bool => in_array($type, $asked, true)
                && ($managing || ! in_array($type, self::MANAGERS_ONLY, true))));
            $results = [];
            foreach ($types as $type) {
                $results[$type] = match ($type) {
                    'orders'    => $this->orders($id, $query, $start, $length),
                    'customers' => $this->customers($id, $query, $start, $length),
                    'artifacts' => model(ArtifactMasterModel::class)->searchOfBusiness($id, $query, $start, $length, $archived),
                    'staff'     => model(BusinessClientLinkModel::class)->searchStaff($id, $query, $start, $length, $archived),
                };
            }
        } catch (Throwable $e) {
            log_message('error', $endpoint . ': {message}', ['message' => $e->getMessage()]);

            return ApiResponse::error(lang('Search.loadFailed'), 500);
        }

        return ApiResponse::success(['query' => $query, 'types' => (object) $results]);
    }

    /** the orders, as v1/client/orders searches them, with only what a result shows */
    private function orders(int $businessId, string $query, int $start, int $length): array
    {
        $data = model(SalesOrderModel::class)->listOfBusiness($businessId, $start, $length, [], ltrim($query, '#'));
        $keep = array_flip(['public_id', 'order_number', 'created_at', 'customer_name', 'email_address', 'telephone_number',
            'currency_code', 'total_amount', 'order_status', 'financial_status', 'cancelled_at', 'no_show_at']);

        return ['total' => (int) $data['records_filtered'], 'rows' => array_map(static fn (array $row): array => array_intersect_key($row, $keep), $data['rows'])];
    }

    /** the customers, as v1/client/customers searches them, with only what a result shows */
    private function customers(int $businessId, string $query, int $start, int $length): array
    {
        $data = model(BusinessCustomerModel::class)->listOfBusiness($businessId, $start, $length, $query);
        $keep = array_flip(['public_id', 'customer_name', 'email_address', 'telephone_number', 'order_count', 'last_order_at']);

        return ['total' => (int) $data['records_filtered'], 'rows' => array_map(static fn (array $row): array => array_intersect_key($row, $keep), $data['rows'])];
    }

    private function actorId(): int
    {
        return (int) service('authContext')->account()['id'];
    }

    /**
     * The JSON body as an array: [] when there is none, null when it cannot be read or is a list
     * @return array|null
     */
    private function jsonInput(): ?array
    {
        if (trim((string) $this->request->getBody()) === '') {
            return [];
        }

        try {
            $input = $this->request->getJSON(true);
        } catch (HTTPException) {
            return null;
        }

        return is_array($input) && ($input === [] || ! array_is_list($input)) ? $input : null;
    }
}

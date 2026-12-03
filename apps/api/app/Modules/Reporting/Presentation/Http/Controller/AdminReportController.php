<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Presentation\Http\Controller;

use App\Modules\Reporting\Application\ComposeProfitReport;
use App\Modules\Reporting\Presentation\Http\Request\ProfitReportRequest;
use App\Modules\Reporting\Presentation\Http\Resource\ProfitReportResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Presentation\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Reports composed from other modules' exported read models.
 *
 * Authorization is the route's: `store.can:report.read` checks both the
 * permission and the membership, and there is no object here for a policy to
 * guard - the report is built for the store the request resolved to and
 * cannot name another one. `report.read` reaches the owner and the manager
 * and nobody else (see RolePermissionSeeder), which is deliberate: what the
 * shop earns and spends is not counter information.
 */
final class AdminReportController extends Controller
{
    public function __construct(private readonly ComposeProfitReport $profitReport) {}

    /** Doanh thu - giá vốn - chi phí, for one window. */
    public function profit(ProfitReportRequest $request, StoreContext $storeContext): JsonResponse
    {
        $store = $storeContext->require();
        $timeZone = $storeContext->timezone();

        // Defaulting to the store's own today, not the server's: a request
        // without a window means "how is today going", and which day that is
        // depends on where the shop is (CLAUDE.md section 6).
        $today = CarbonImmutable::now($timeZone)->startOfDay();
        $from = $request->from() ?? $today->utc();
        $to = $request->to() ?? $today->addDay()->utc();

        return (new ProfitReportResource(
            $this->profitReport->forRange($store->id, $from, $to, $timeZone),
        ))->response();
    }
}

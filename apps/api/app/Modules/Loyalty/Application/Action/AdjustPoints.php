<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Application\Action;

use App\Modules\Loyalty\Domain\Contract\LoyaltyLedger;
use App\Modules\Loyalty\Domain\Entity\LedgerEntry;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Credits points to a member by hand: a goodwill gift or a correction.
 *
 * Add-only by decision (2026-12-12): nothing here can take points away. A
 * reason is mandatory and so is the acting staff member, because no order
 * vouches for these points. Only phones the store has actually seen (an order
 * or an existing ledger row) are accepted, so a typo cannot mint a stray member.
 */
final readonly class AdjustPoints
{
    public const int MAX_POINTS = 100_000;

    public function __construct(
        private LoyaltyLedger $ledger,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(string $storeId, string $phone, int $points, string $note, string $actorId): LedgerEntry
    {
        if ($points < 1 || $points > self::MAX_POINTS) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'Points must be between 1 and '.self::MAX_POINTS,
                [['field' => 'points', 'message' => 'Số điểm phải từ 1 đến '.self::MAX_POINTS.'.']],
            );
        }

        return DB::transaction(function () use ($storeId, $phone, $points, $note, $actorId): LedgerEntry {
            if (! $this->ledger->knowsPhone($storeId, $phone)) {
                throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Member not found');
            }

            $entry = $this->ledger->recordAdjustment($storeId, $phone, $points, $actorId, $note);

            $this->audit->record(
                AuditEntry::for('loyalty.points.adjust', 'loyalty_member', $phone, [
                    'points' => $points,
                    'note' => $note,
                ])->inStore($storeId)->by($actorId),
            );

            return $entry;
        });
    }
}

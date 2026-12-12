<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Presentation\Http\Request;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The window a profit report is asked for.
 *
 * Instants, not dates: the caller is the dashboard, which already computes the
 * boundaries of "hôm nay" in the store's timezone and filters the order list
 * on exactly the same two values. Sending dates instead would make this
 * endpoint recompute a day boundary the client has already decided, and the
 * two answers would differ by an hour for anyone who changed the store's
 * timezone.
 */
final class ProfitReportRequest extends FormRequest
{
    /** A little over a year. Beyond this the window is a data export, not a screen. */
    public const int MAX_WINDOW_DAYS = 400;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after:from'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'to.after' => 'Thời điểm kết thúc phải sau thời điểm bắt đầu.',
        ];
    }

    /**
     * A window nobody wants to read on a dashboard is a window nobody should
     * be able to ask a database for either: without this, one request could
     * aggregate a decade.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $scoped): void {
            // The date rules above have already run; anything malformed is
            // reported there, and parsing it here would only throw.
            if ($scoped->errors()->hasAny(['from', 'to'])) {
                return;
            }

            $from = $this->instant('from');
            $to = $this->instant('to');

            if ($from === null || $to === null) {
                return;
            }

            if ((int) $from->diffInDays($to) > self::MAX_WINDOW_DAYS) {
                $scoped->errors()->add('to', 'Khoảng thời gian quá dài, tối đa '.self::MAX_WINDOW_DAYS.' ngày.');
            }
        });
    }

    /** Null when the caller did not say; the controller fills in the store's today. */
    public function from(): ?CarbonImmutable
    {
        return $this->instant('from');
    }

    public function to(): ?CarbonImmutable
    {
        return $this->instant('to');
    }

    private function instant(string $key): ?CarbonImmutable
    {
        $value = $this->input($key);

        return is_string($value) && trim($value) !== ''
            ? CarbonImmutable::parse($value)->utc()
            : null;
    }
}

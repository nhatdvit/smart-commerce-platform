<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Presentation\Http\Request;

use App\Modules\Loyalty\Application\Action\AdjustPoints;
use Illuminate\Foundation\Http\FormRequest;

/** Credits points to a member by hand; the reason is required. */
final class AdjustPointsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'points' => ['required', 'integer', 'min:1', 'max:'.AdjustPoints::MAX_POINTS],
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'points.required' => 'Vui lòng nhập số điểm.',
            'points.integer' => 'Số điểm phải là số nguyên.',
            'points.min' => 'Số điểm phải lớn hơn 0.',
            'points.max' => 'Mỗi lần chỉ được cộng tối đa '.AdjustPoints::MAX_POINTS.' điểm.',
            'note.required' => 'Vui lòng nhập lý do cộng điểm.',
            'note.min' => 'Lý do quá ngắn.',
        ];
    }

    public function points(): int
    {
        /** @var int|string $points */
        $points = $this->validated()['points'];

        return (int) $points;
    }

    public function note(): string
    {
        /** @var string $note */
        $note = $this->validated()['note'];

        return trim($note);
    }
}

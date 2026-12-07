<?php

declare(strict_types=1);

namespace App\Modules\Store\Presentation\Http\Request;

use App\Modules\Store\Application\DTO\StoreProfileInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The shop's public contact details.
 *
 * Every field is `nullable` and none is `sometimes`: this is a whole
 * replacement, so a key the client leaves out clears that channel. The form
 * sends all nine boxes, which is the only client there is.
 *
 * The five links are validated as absolute http(s) URLs. The protocols are
 * named explicitly rather than left to a bare `url`, which accepts every
 * scheme the validator recognises, and these values are rendered as an `href`
 * by the storefront. The database repeats the scheme check as a CHECK
 * constraint, so the guarantee does not depend on this class being the only
 * writer.
 */
final class UpdateStoreProfileRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $link = ['nullable', 'string', 'max:255', Rule::url()->protocols(['http', 'https'])];

        return [
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:254'],
            'address' => ['nullable', 'string', 'max:500'],
            'address_note' => ['nullable', 'string', 'max:500'],
            'facebook_url' => $link,
            'zalo_url' => $link,
            'tiktok_url' => $link,
            'instagram_url' => $link,
            'youtube_url' => $link,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.email' => 'Email chưa hợp lệ.',
            'phone.max' => 'Số điện thoại tối đa 20 ký tự.',
            'facebook_url.url' => 'Liên kết Facebook phải bắt đầu bằng http:// hoặc https://.',
            'zalo_url.url' => 'Liên kết Zalo phải bắt đầu bằng http:// hoặc https:// (VD: https://zalo.me/0901234567).',
            'tiktok_url.url' => 'Liên kết TikTok phải bắt đầu bằng http:// hoặc https://.',
            'instagram_url.url' => 'Liên kết Instagram phải bắt đầu bằng http:// hoặc https://.',
            'youtube_url.url' => 'Liên kết YouTube phải bắt đầu bằng http:// hoặc https://.',
        ];
    }

    public function toInput(): StoreProfileInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return new StoreProfileInput(
            phone: $this->text($data, 'phone'),
            email: $this->text($data, 'email'),
            address: $this->text($data, 'address'),
            addressNote: $this->text($data, 'address_note'),
            facebookUrl: $this->text($data, 'facebook_url'),
            zaloUrl: $this->text($data, 'zalo_url'),
            tiktokUrl: $this->text($data, 'tiktok_url'),
            instagramUrl: $this->text($data, 'instagram_url'),
            youtubeUrl: $this->text($data, 'youtube_url'),
        );
    }

    /** @param array<string, mixed> $data */
    private function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}

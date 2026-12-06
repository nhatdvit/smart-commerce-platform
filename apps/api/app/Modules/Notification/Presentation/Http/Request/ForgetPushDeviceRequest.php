<?php

declare(strict_types=1);

namespace App\Modules\Notification\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

final class ForgetPushDeviceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['endpoint' => ['required', 'string', 'max:1000']];
    }

    public function endpoint(): string
    {
        return $this->string('endpoint')->toString();
    }
}

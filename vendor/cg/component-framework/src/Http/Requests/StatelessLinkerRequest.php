<?php

namespace Cg\ComponentFramework\Http\Requests;

use Cg\ComponentFramework\Support\Linker\LinkerMode;
use Cg\ComponentFramework\Support\Linker\LinkerRegistry;
use Cg\ComponentFramework\Support\Linker\LinkerResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\URL;

class StatelessLinkerRequest extends FormRequest
{
    protected bool $registryRejected = false;

    public function authorize(): bool
    {
        $signedUser = $this->query('user');

        if (! is_string($signedUser)
            || ! ctype_digit($signedUser)
            || (int) $signedUser !== (int) $this->user()?->id) {
            return false;
        }

        $alias = (string) $this->route('alias');
        $this->registryRejected = LinkerRegistry::resolve($alias) === null
            || LinkerRegistry::mode($alias) !== LinkerMode::Stateless;

        return ! $this->registryRejected;
    }

    public function rules(): array
    {
        return [
            'method' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9]*$/'],
            'args' => ['nullable', 'array'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $absoluteExpiresAt = $this->query('absolute_expires_at');

        if (! URL::hasValidSignature($this)
            || ! is_string($absoluteExpiresAt)
            || ! ctype_digit($absoluteExpiresAt)
            || (int) $absoluteExpiresAt <= now()->timestamp) {
            throw new HttpResponseException(response()->json(
                LinkerResponse::expired()->toArray(),
                409,
            ));
        }
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json(
            LinkerResponse::policy()->toArray(),
            $this->registryRejected ? 404 : 403,
        ));
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(
            LinkerResponse::validation($validator->errors()->toArray())->toArray(),
            422,
        ));
    }
}

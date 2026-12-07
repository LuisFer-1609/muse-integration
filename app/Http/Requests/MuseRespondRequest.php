<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MuseRespondRequest extends FormRequest
{
    /**
     * Authorization is enforced by the `muse.token` middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('message'))) {
            $this->merge([
                'message' => trim($this->input('message')),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:1', 'max:4000'],
            'sender_id' => ['nullable', 'string', 'max:120'],
            'message_id' => ['nullable', 'string', 'max:191'],
            'channel' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:120'],
            'system_prompt' => ['nullable', 'string', 'max:4000'],
            'constraints' => ['nullable', 'array'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant,system'],
            'history.*.content' => ['required_with:history', 'string', 'min:1', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'El campo message es obligatorio y debe contener texto.',
            'message.string' => 'El campo message debe ser una cadena de texto.',
            'message.min' => 'El campo message no puede estar vacío.',
            'history.*.role.in' => 'Cada elemento de history debe tener un role válido (user, assistant o system).',
        ];
    }
}

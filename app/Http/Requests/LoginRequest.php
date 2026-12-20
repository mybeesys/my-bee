<?php

namespace App\Http\Requests;

class LoginRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    protected function prepareForValidation(): void
    {
        $identifier = $this->input('email_or_phone')
            ?? $this->input('email')
            ?? $this->input('phone')
            ?? $this->input('username');

        if (is_string($identifier) && trim($identifier) !== '') {
            $this->merge(['email_or_phone' => trim($identifier)]);
        }
    }

    public function rules(): array
    {
        return [
            'email_or_phone' => ['required'],
            'password' => ['required'],
            'fcm_token' => ['nullable', 'string'],
            'fcmToken' => ['nullable', 'string'],
            'firebase_token' => ['nullable', 'string'],
            'device_token' => ['nullable', 'string'],
            'device_id' => ['nullable', 'string'],
        ];
    }

    public function messages()
    {
        return [
            'email_or_phone.required' => __('messages.email_or_phone_required'),
        ];
    }
}

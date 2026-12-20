<?php

namespace App\Http\Requests\Admin;

use App\Models\User;  
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        
        $userId = $this->route('user') instanceof User
            ? $this->route('user')->id : $this->route('user');

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'user_name' => ['required', 'string', 'max:255', Rule::unique('users', 'user_name')->ignore($userId)],
            'email'     => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'is_admin'  => ['required', 'in:0,1'],
            'is_active' => ['nullable', 'boolean'],
            'password'  => ['nullable', 'string', 'min:8'],
            'image'     => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
            
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $editedUser = $this->route('user');

            // Only when the admin is editing his own account
            if (! $editedUser instanceof User || ! $editedUser->is($this->user())) {
                return;
            }

            if ((int) $this->input('is_admin') !== 1) {
                $validator->errors()->add('is_admin', 'You cannot remove your own admin role.');
            }

            if (! $this->boolean('is_active')) {
                $validator->errors()->add('is_active', 'You cannot deactivate your own account.');
            }
        });
    }
}

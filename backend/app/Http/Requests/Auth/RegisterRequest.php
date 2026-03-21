<?php
namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // email должен быть валидным email-ом и уникальным в таблице users
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            // confirmed требует, чтобы фронтенд прислал поле password_confirmation
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}

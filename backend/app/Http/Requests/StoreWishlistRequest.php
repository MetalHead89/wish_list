<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Проверка прав (кто может выполнять запрос). В нашем случае это решает middleware auth, поэтому ставим true
    }

    /**
     * Правила валидации
     */
    public function rules(): array
    {
        return [
            // Поле 'title' обязательно, это должна быть строка, максимум 255 символов (чтобы влезло в БД)
            'title' => ['required', 'string', 'max:255'],

            // Описание можно не передавать (nullable). Но если передали - это должна быть строка до 2000 символов
            'description' => ['nullable', 'string', 'max:2000'],

            // is_public обязано быть логическим типом (true/false, или 1/0)
            'is_public' => ['boolean'],
        ];
    }

    /**
     * Пользовательские сообщения об ошибках (перевод на русский)
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Название вишлиста обязательно',
            'title.max' => 'Название не должно превышать 255 символов',
        ];
    }
}

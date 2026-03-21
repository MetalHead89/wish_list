<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Права теперь проверяются через Gate/Policy в самом контроллере
    }

    public function rules(): array
    {
        return [
            // В Update-запросе поля могут быть не обязательными (иногда меняют только title, иногда description)
            // Поэтому используем sometimes (проверять только если поле передано)
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['boolean'],
        ];
    }
}

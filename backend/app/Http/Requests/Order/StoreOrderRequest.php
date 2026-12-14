<?php

namespace App\Http\Requests\Order;

use App\Enums\EventStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Le navigateur n'envoie que des identifiants et des noms : ni prix, ni devise, ni total.
 */
class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        $this->merge([
            'items' => array_map(fn ($item) => is_array($item) && is_string($item['attendee_name'] ?? null)
                ? [...$item, 'attendee_name' => preg_replace('/\s+/u', ' ', trim($item['attendee_name']))]
                : $item, $items),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'event' => ['required', 'uuid', Rule::exists('events', 'uuid')
                ->where('status', EventStatus::Published->value)
                ->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1', 'max:'.config('payments.orders.max_tickets_per_order')],
            'items.*' => ['required', 'array:ticket_type,attendee_name'],
            'items.*.ticket_type' => ['required', 'uuid'],
            'items.*.attendee_name' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\pL\pM\s\'’.-]+$/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event.exists' => 'Cet événement n’est pas en vente.',
            'items.max' => 'Au plus :max billets par commande.',
            'items.*.attendee_name.regex' => 'Le nom du participant ne peut contenir que des lettres, espaces, apostrophes et tirets.',
        ];
    }
}

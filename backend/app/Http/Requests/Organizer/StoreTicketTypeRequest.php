<?php

namespace App\Http\Requests\Organizer;

use App\Enums\Currency;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTicketTypeRequest extends FormRequest
{
    /**
     * Autorisation avant validation : l'événement d'autrui répond 404, jamais 422.
     */
    public function authorize(): bool
    {
        Gate::authorize('manageTicketTypes', $this->route('event'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(TicketTypeInput::sanitize($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Event $event */
        $event = $this->route('event');

        return [
            'name' => [
                'required', 'string', 'min:2', 'max:100',
                Rule::unique('ticket_types', 'name')->where('event_id', $event->id)->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            // Montant entier en unités mineures (centimes) : jamais de flottant
            'price' => ['required', 'integer', 'min:1', 'max:'.TicketTypeInput::MAX_PRICE],
            'currency' => ['required', Rule::enum(Currency::class)],
            'quantity_total' => ['required', 'integer', 'min:1', 'max:'.TicketTypeInput::MAX_QUANTITY],
            'max_per_order' => ['sometimes', 'integer', 'min:1', 'max:'.TicketTypeInput::MAX_PER_ORDER, 'lte:quantity_total'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date', 'after:sale_starts_at', 'before_or_equal:'.$event->ends_at->toIso8601String()],
        ];
    }
}

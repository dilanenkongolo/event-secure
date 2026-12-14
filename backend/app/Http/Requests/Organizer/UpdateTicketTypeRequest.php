<?php

namespace App\Http\Requests\Organizer;

use App\Enums\Currency;
use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Les règles qui dépendent du stock (quantité sous les ventes, prix figé)
 * sont vérifiées par TicketTypeService, sous verrou de ligne.
 */
class UpdateTicketTypeRequest extends FormRequest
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
        /** @var TicketType $ticketType */
        $ticketType = $this->route('ticketType');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'min:2', 'max:100',
                Rule::unique('ticket_types', 'name')
                    ->where('event_id', $event->id)
                    ->whereNull('deleted_at')
                    ->ignore($ticketType->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'price' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.TicketTypeInput::MAX_PRICE],
            'currency' => ['sometimes', 'required', Rule::enum(Currency::class)],
            'quantity_total' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.TicketTypeInput::MAX_QUANTITY],
            'max_per_order' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.TicketTypeInput::MAX_PER_ORDER],
            'sale_starts_at' => ['sometimes', 'nullable', 'date'],
            'sale_ends_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:'.$event->ends_at->toIso8601String()],
        ];
    }
}

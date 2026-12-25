<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Models\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventRequest extends FormRequest
{
    /** Champs figés dès la première vente (pas de changement de date sans notifier les acheteurs). */
    public const LOCKED_AFTER_SALE = ['venue', 'starts_at', 'ends_at', 'doors_open_at'];

    /**
     * Autorisation avant validation : l'événement d'autrui répond 404, jamais 422.
     */
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('event'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(EventInput::sanitize($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'venue' => ['sometimes', 'required', 'uuid', 'exists:venues,uuid'],
            'category' => ['sometimes', 'required', 'string', 'exists:event_categories,slug'],
            'starts_at' => ['sometimes', 'required', 'date', 'after:now'],
            'ends_at' => ['sometimes', 'required', 'date'],
            'doors_open_at' => ['sometimes', 'nullable', 'date'],
            'plan' => ['sometimes', 'string', Rule::in([Plan::DISCOVERY, Plan::STANDARD, Plan::PREMIUM, Plan::SUBSCRIPTION])],
        ];
    }

    /**
     * Cohérence des dates sur la combinaison « valeurs envoyées + valeurs actuelles ».
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Event $event */
            $event = $this->route('event');

            if ($event->hasSales()) {
                foreach (self::LOCKED_AFTER_SALE as $field) {
                    if ($this->has($field)) {
                        $validator->errors()->add($field, 'Ce champ ne peut plus être modifié : des billets ont déjà été vendus.');
                    }
                }

                return;
            }

            $startsAt = $this->has('starts_at') ? CarbonImmutable::parse($this->input('starts_at')) : $event->starts_at;
            $endsAt = $this->has('ends_at') ? CarbonImmutable::parse($this->input('ends_at')) : $event->ends_at;
            $doorsOpenAt = $this->has('doors_open_at')
                ? ($this->input('doors_open_at') ? CarbonImmutable::parse($this->input('doors_open_at')) : null)
                : $event->doors_open_at;

            if ($endsAt->lte($startsAt)) {
                $validator->errors()->add('ends_at', 'La fin doit être postérieure au début.');
            }

            if ($doorsOpenAt !== null && $doorsOpenAt->gt($startsAt)) {
                $validator->errors()->add('doors_open_at', "L'ouverture des portes doit précéder le début.");
            }
        }];
    }
}

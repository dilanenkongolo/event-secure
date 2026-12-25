<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    /**
     * Autorisation avant validation : l'événement d'autrui répond 404, jamais 422.
     */
    public function authorize(): bool
    {
        Gate::authorize('create', Event::class);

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
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'venue' => ['required', 'uuid', 'exists:venues,uuid'],
            'category' => ['required', 'string', 'exists:event_categories,slug'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'doors_open_at' => ['nullable', 'date', 'before_or_equal:starts_at', 'after:now'],
            'plan' => ['sometimes', 'string', Rule::in([Plan::DISCOVERY, Plan::STANDARD, Plan::PREMIUM, Plan::SUBSCRIPTION])],
        ];
    }
}

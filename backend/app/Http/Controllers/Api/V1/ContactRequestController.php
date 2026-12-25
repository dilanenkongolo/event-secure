<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\ContactRequest;
use App\Models\User;
use App\Notifications\NewContactRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Contrat sur mesure et demandes spéciales des organisateurs (formulaire et WhatsApp).
 */
class ContactRequestController extends Controller
{
    /** Coordonnées publiques de l'équipe commerciale (WhatsApp et e-mail configurés côté serveur). */
    public function info(): JsonResponse
    {
        $number = preg_replace('/\D/', '', (string) config('contact.whatsapp_number'));

        // Format local (0971…) : wa.me exige l'indicatif pays, le 0 est remplacé par 243
        if (str_starts_with($number, '0')) {
            $number = config('contact.country_code').substr($number, 1);
        }

        $countryCode = (string) config('contact.country_code');
        $email = trim((string) config('contact.email'));

        return response()->json(['data' => [
            'whatsapp' => $number !== '' ? $number : null,
            // Affichage local pour les numéros du pays : « 0971 428 243 »
            'phone_display' => $number === '' ? null : (str_starts_with($number, $countryCode)
                ? preg_replace('/^(\d{4})(\d{3})(\d+)$/', '$1 $2 $3', '0'.substr($number, strlen($countryCode)))
                : '+'.$number),
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'topic' => ['required', Rule::in(array_keys(ContactRequest::TOPICS))],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{9,20}$/'],
            'expected_tickets' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'message' => ['required', 'string', 'min:20', 'max:2000'],
        ], [
            'phone.regex' => 'Numéro de téléphone invalide (ex. +243 81 234 5678).',
            'message.min' => 'Décrivez votre besoin en quelques phrases (20 caractères au moins).',
        ]);

        /** @var User $user */
        $user = $request->user();

        $contact = new ContactRequest;
        $contact->forceFill([
            'user_id' => $user->id,
            'topic' => $data['topic'],
            'company' => isset($data['company']) ? trim($data['company']) : null,
            'phone' => isset($data['phone']) ? trim($data['phone']) : null,
            'expected_tickets' => $data['expected_tickets'] ?? null,
            'message' => trim($data['message']),
            'ip' => $request->ip(),
        ])->save();

        Log::info('contact_request.created', ['request' => $contact->uuid, 'user' => $user->uuid, 'topic' => $contact->topic]);

        $admins = User::role(Role::Admin->value)->get();
        Notification::send($admins, new NewContactRequest($contact, $user->name, $user->email));

        return response()->json(['data' => ['uuid' => $contact->uuid, 'status' => $contact->status]], 201);
    }
}

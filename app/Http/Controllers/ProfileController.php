<?php

namespace App\Http\Controllers;

use App\Models\HomepageSetting;
use App\Rules\NotReservedUsername;
use App\Services\ProfileCompletionService;
use App\Services\Treasury\TreasuryService;
use App\Services\VeterancyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    public function show(
        Request $request,
        ProfileCompletionService $profileCompletionService,
        TreasuryService $treasuryService,
    ): View {
        $user = $request->user()->load([
            'promo',
            'status',
            'currentRecruitmentPeriod.tutor',
            'tutor',
            'sqaGroups',
            'mainSqaGroup',
        ]);

        $statusHistory = $user->statusHistory()
            ->with(['fromStatus', 'toStatus', 'changedBy'])
            ->where('source', '!=', 'baseline')
            ->reorder()
            ->orderByDesc('changed_at')
            ->orderByDesc('id')
            ->get();

        $profileCompletion = $profileCompletionService->forUser($user);
        $veterancyService = app(VeterancyService::class);
        $veterancy = $veterancyService->summary($user);
        $veterancyLevel = $veterancyService->recognizedLevel($user);
        $linkedAccountSettings = HomepageSetting::current();
        $treasuryPrivateVisible = $treasuryService->canViewPrivateBalance($user);
        $treasuryMember = null;
        $treasuryMemberUnavailable = false;

        if ($treasuryPrivateVisible) {
            try {
                $treasuryMember = $treasuryService->memberOverview($user);
            } catch (Throwable $exception) {
                report($exception);
                $treasuryMemberUnavailable = true;
            }
        }

        return view('profile.show', compact(
            'user',
            'profileCompletion',
            'veterancy',
            'veterancyLevel',
            'statusHistory',
            'linkedAccountSettings',
            'treasuryPrivateVisible',
            'treasuryMember',
            'treasuryMemberUnavailable',
        ));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validateWithBag(
            'profileUpdate',
            [
                'nick' => [
                    'required',
                    'string',
                    'min:3',
                    'max:30',
                    'regex:/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/',

                    Rule::when(
                        $request->input('nick') !== $user->nick,
                        [
                            new NotReservedUsername(),
                        ],
                    ),

                    Rule::unique('users', 'nick')->ignore($user),
                ],

                'email' => [
                    'required',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($user),
                ],

                'quote' => [
                    'nullable',
                    'string',
                    'max:500',
                ],

                'birth_at' => [
                    'nullable',
                    'date',
                    'before_or_equal:today',
                ],

                'birthday_public' => [
                    'nullable',
                    'boolean',
                ],

                'birthday_visibility_reviewed' => [
                    'nullable',
                    'boolean',
                ],

                'image' => [
                    'nullable',
                    File::image()
                        ->max('2mb')
                        ->dimensions(
                            Rule::dimensions()
                                ->maxWidth(1600)
                                ->maxHeight(1600)
                        ),
                ],
            ],
            [
                'nick.required' => 'El nick es obligatorio.',
                'nick.min' => 'El nick debe tener al menos 3 caracteres.',
                'nick.max' => 'El nick no puede tener más de 30 caracteres.',
                'nick.regex' => 'El nick solo puede contener letras sin tildes, números, guiones, guiones bajos y puntos.',
                'nick.unique' => 'Este nick ya está en uso.',

                'email.required' => 'El correo electrónico es obligatorio.',
                'email.email' => 'Introduce un correo electrónico válido.',
                'email.unique' => 'Este correo electrónico ya está en uso.',

                'quote.max' => 'La frase no puede superar los 500 caracteres.',
                'birth_at.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',

                'image.max' => 'La imagen no puede superar los 2 MB.',
                'image.image' => 'El archivo debe ser una imagen válida.',
                'image.dimensions' => 'La imagen no puede superar 1600 × 1600 píxeles.',
            ],
        );

        $newEmail = Str::lower(trim($validated['email']));

        $emailChanged = Str::lower((string) $user->email) !== $newEmail;

        $oldImage = $user->image;
        $newImage = null;

        if ($request->hasFile('image')) {
            $newImage = $request
                ->file('image')
                ->store(
                    "profile-images/{$user->id}",
                    'public',
                );
            if (is_string($newImage) && $newImage !== '') {
                app(\App\Services\FileAuditService::class)->uploaded($request->file('image')->getClientOriginalName(), 'public', $newImage, $user, 'image');
            }
        }

        try {
            $user->fill([
                'nick' => $validated['nick'],
                'email' => $newEmail,
                'quote' => $validated['quote'] ?? null,
                'birth_at' => $validated['birth_at'] ?? null,
                'birthday_public' => $request->boolean('birthday_public'),
            ]);

            if ($request->boolean('birthday_visibility_reviewed')) {
                $user->birthday_visibility_confirmed_at = now();
            }

            if ($newImage !== null) {
                $user->image = $newImage;
            }

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();
        } catch (Throwable $exception) {
            if ($newImage !== null) {
                app(\App\Services\FileAuditService::class)->delete('public', $newImage, $user, 'image');
            }

            throw $exception;
        }

        if (
            $newImage !== null
            && filled($oldImage)
            && $oldImage !== $newImage
        ) {
            app(\App\Services\FileAuditService::class)->delete('public', $oldImage, $user, 'image');
        }

        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);

                return redirect()
                    ->route('profile.show')
                    ->with(
                        'warning',
                        'Los datos se guardaron, pero no se pudo enviar el correo de verificación. Revisa la configuración de correo o utiliza el botón para reenviarlo.',
                    );
            }
        }

        return redirect()
            ->route('profile.show')
            ->with(
                'status',
                $emailChanged
                    ? 'profile-updated-email-changed'
                    : 'profile-updated',
            );
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag(
            'passwordUpdate',
            [
                'current_password' => [
                    'required',
                    'current_password',
                ],

                'password' => [
                    'required',
                    'confirmed',
                    Password::min(8),
                ],
            ],
            [
                'current_password.required' => 'Introduce tu contraseña actual.',
                'current_password.current_password' => 'La contraseña actual no es correcta.',

                'password.required' => 'Introduce la nueva contraseña.',
                'password.confirmed' => 'La confirmación de la contraseña no coincide.',
                'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            ],
        );

        $user = $request->user();

        $user->update([
            'password' => $validated['password'],
        ]);

        app(\App\Services\AuditLogger::class)
            ->security(
                event: 'password_changed',
                subject: $user,
                properties: [
                    'method' => 'profile',
                ],
                causer: $user,
            );

        $request->session()->regenerate();

        return redirect()
            ->route('profile.show')
            ->with('status', 'password-updated');
    }

    public function deleteImage(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (filled($user->image)) {
            app(\App\Services\FileAuditService::class)->delete('public', $user->image, $user, 'image');

            $user->forceFill([
                'image' => null,
            ])->save();
        }

        return redirect()
            ->route('profile.show')
            ->with('status', 'image-deleted');
    }

    public function sendVerification(
        Request $request,
    ): RedirectResponse {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()
                ->route('profile.show')
                ->with('status', 'email-already-verified');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('profile.show')
                ->with(
                    'warning',
                    'No se pudo enviar el correo de verificación. Revisa la configuración de correo de Laravel.',
                );
        }

        return redirect()
            ->route('profile.show')
            ->with('status', 'verification-link-sent');
    }
}
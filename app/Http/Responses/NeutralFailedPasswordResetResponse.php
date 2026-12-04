<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antwort auf ein gescheitertes Zurücksetzen über /reset-password. Der Password-Broker unterscheidet
 * „unbekannte E-Mail“ und „ungültiger Schlüssel“; beides bekommt hier dieselbe Meldung, damit sich über
 * das Formular nicht ermitteln lässt, ob ein Konto existiert.
 */
class NeutralFailedPasswordResetResponse implements FailedPasswordResetResponseContract
{
    public function __construct(protected string $status)
    {
    }

    /**
     * Signatur ohne nativen Typ wie im Fortify-Contract.
     *
     * @throws ValidationException
     */
    public function toResponse($request): Response
    {
        $message = trans($this->neutralStatus());

        if ($request->wantsJson()) {
            throw ValidationException::withMessages([
                'email' => [$message],
            ]);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => $message]);
    }

    private function neutralStatus(): string
    {
        return $this->status === PasswordBroker::INVALID_USER ? PasswordBroker::INVALID_TOKEN : $this->status;
    }
}

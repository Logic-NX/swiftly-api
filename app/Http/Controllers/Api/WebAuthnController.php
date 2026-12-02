<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;

class WebAuthnController extends Controller
{
    public function status(Request $request)
    {
        return response()->json([
            'enabled' => $request->user()->hasPasskeysEnabled(),
            'count'   => $request->user()->passkeys()->count(),
        ]);
    }

    public function index(Request $request)
{
    $passkeys = $request->user()->passkeys()
        ->latest()
        ->get(['id', 'name', 'created_at', 'last_used_at']);

    return response()->json($passkeys);
}

public function destroy(Request $request, Passkey $passkey, DeletePasskey $deletePasskey)
{
    if ($passkey->user_id !== $request->user()->id) {
        return response()->json(['error' => 'No autorizado.'], 403);
    }

    $deletePasskey($request->user(), $passkey);

    return response()->json(['message' => 'Dispositivo biométrico eliminado.']);
}

    public function registerOptions(Request $request, GenerateRegistrationOptions $generateOptions)
    {
        $user = $request->user();
        $options = $generateOptions($user);

        Cache::put(
            "passkey_reg_{$user->id}",
            WebAuthn::toJson($options),
            now()->addMinutes(5)
        );

        return response()->json(WebAuthn::toBrowserArray($options));
    }

    public function register(Request $request, StorePasskey $storePasskey)
    {
        $request->validate([
            'credential' => 'required|array',
            'name'       => 'nullable|string|max:100',
        ]);

        $user = $request->user();
        $optionsJson = Cache::pull("passkey_reg_{$user->id}");

        if (!$optionsJson) {
            return response()->json(['error' => 'El reto biométrico expiró. Intenta de nuevo.'], 422);
        }

        try {
            $options = WebAuthn::fromJson($optionsJson, PublicKeyCredentialCreationOptions::class);
            $credential = WebAuthn::fromJson(json_encode($request->input('credential')), PublicKeyCredential::class);

            $storePasskey(
                $user,
                $request->input('name', 'Dispositivo Swiftly'),
                $credential,
                $options
            );

            return response()->json(['message' => 'Huella / Face ID activado correctamente.'], 201);
        } catch (InvalidPasskeyException $e) {
            return response()->json(['error' => 'No se pudo validar la credencial biométrica.'], 422);
        }
    }

    public function loginOptions(Request $request, GenerateVerificationOptions $generateOptions)
    {
        $user = $request->filled('email')
            ? User::where('email', $request->input('email'))->first()
            : null;

        $options = $generateOptions($user);
        $challengeId = Str::uuid()->toString();

        Cache::put(
            "passkey_login_{$challengeId}",
            [
                'options' => WebAuthn::toJson($options),
                'user_id' => $user?->id,
            ],
            now()->addMinutes(5)
        );

        return response()->json([
            'challenge_id' => $challengeId,
            'options'      => WebAuthn::toBrowserArray($options),
        ]);
    }

    public function login(Request $request, VerifyPasskey $verifyPasskey)
    {
        $request->validate([
            'challenge_id' => 'required|string',
            'credential'   => 'required|array',
        ]);

        $cached = Cache::pull("passkey_login_{$request->input('challenge_id')}");

        if (!$cached) {
            return response()->json(['error' => 'El reto biométrico expiró. Intenta de nuevo.'], 422);
        }

        try {
            $options = WebAuthn::fromJson($cached['options'], PublicKeyCredentialRequestOptions::class);
            $user = $cached['user_id'] ? User::find($cached['user_id']) : null;
            $credential = WebAuthn::fromJson(json_encode($request->input('credential')), PublicKeyCredential::class);

            $passkey = $verifyPasskey($credential, $options, $user);

            $authenticatedUser = $user ?? User::find($passkey->user_id);

            if (!$authenticatedUser) {
                return response()->json(['error' => 'Usuario no encontrado.'], 404);
            }

            $token = $authenticatedUser->createToken('swiftly-passkey')->plainTextToken;

          return response()->json([
                'token' => $token,
                'user'  => $authenticatedUser,
            ]);
        } catch (InvalidPasskeyException $e) {
            return response()->json(['error' => 'Verificación biométrica inválida.'], 422);
        }
    }
}
<?php

namespace App\Http\Controllers\Api;

use App\Domain\Clients\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Sessão da API (Sanctum): o mesmo utilizador e os mesmos papéis do painel.
 */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'dispositivo' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $dados['email'])->first();

        if (! $user || ! Hash::check($dados['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email ou palavra-passe incorrectos.']);
        }

        if (! $user->isStaff()) {
            throw ValidationException::withMessages(['email' => 'Este utilizador não tem acesso à plataforma de agentes.']);
        }

        $token = $user->createToken($dados['dispositivo'] ?? 'pagina-agentes')->plainTextToken;

        return response()->json(['token' => $token, 'utilizador' => $this->perfil($user)]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['utilizador' => $this->perfil($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function perfil(User $user): array
    {
        $papel = $user->getRoleNames()->first();

        return [
            'id' => $user->id,
            'nome' => $user->name,
            'email' => $user->email,
            'papel' => $papel,
            'papel_nome' => Role::tryFrom((string) $papel)?->label(),
            'pode_aprovar' => $user->canApprove(),
            'pode_pedido_interno' => $user->isDireccao(),
        ];
    }
}

<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenExpiredException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

uses(RefreshDatabase::class);

describe('POST /api/auth/login', function () {
    it('retorna access_token, token_type e expires_in para credenciais válidas', function () {
        $password = 'Senha@123';
        $user = User::factory()->create([
            'email' => 'usuario@ses.mt.gov.br',
            'password' => Hash::make($password),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'access_token',
                'token_type',
                'expires_in',
            ])
            ->assertJson([
                'token_type' => 'bearer',
            ]);
    });

    it('retorna 401 quando as credenciais são inválidas', function () {
        $user = User::factory()->create([
            'email' => 'usuario@ses.mt.gov.br',
            'password' => Hash::make('SenhaCorreta@123'),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'SenhaErrada@123',
        ])
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Credenciais inválidas.',
            ]);
    });
});

describe('Rotas protegidas por auth:api', function () {
    it('bloqueia acesso sem token em me, logout e refresh', function () {
        $this->getJson('/api/auth/me')->assertStatus(401);
        $this->getJson('/api/auth/logout')->assertStatus(401);
        $this->postJson('/api/auth/refresh')->assertStatus(401);
    });

    it('retorna o usuário autenticado com relacionamentos carregados em GET /api/auth/me', function () {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $user->id,
                'email' => $user->email,
            ]);
    });

    it('retorna 401 token_expired quando o JWT está expirado em GET /api/auth/me', function () {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        JWTAuth::shouldReceive('parseToken->authenticate')
            ->once()
            ->andThrow(new TokenExpiredException('Token has expired'));

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertStatus(401)
            ->assertJson([
                'error' => 'token_expired',
            ]);
    });

    it('encerra a sessão em GET /api/auth/logout', function () {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $this->withToken($token)
            ->getJson('/api/auth/logout')
            ->assertOk()
            ->assertJson([
                'message' => 'Successfully logged out',
            ]);
    });

    it('renova o token em POST /api/auth/refresh', function () {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertOk()
            ->assertJsonStructure([
                'access_token',
                'token_type',
                'expires_in',
            ]);
    });
});

describe('POST /api/auth/forgot-password', function () {
    it('valida e-mail obrigatório, formato inválido e inexistente com 422', function () {
        $this->postJson('/api/auth/forgot-password', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/auth/forgot-password', ['email' => 'nao-e-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/auth/forgot-password', ['email' => 'inexistente@ses.mt.gov.br'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    });

    it('envia link de recuperação para e-mail existente', function () {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'usuario@ses.mt.gov.br',
        ]);

        $this->postJson('/api/auth/forgot-password', [
            'email' => $user->email,
        ])
            ->assertOk()
            ->assertJson([
                'message' => 'Link de recuperação de senha enviado para o seu e-mail.',
            ]);
    });

    it('retorna 400 quando o broker não envia o link de recuperação', function () {
        $user = User::factory()->create([
            'email' => 'usuario@ses.mt.gov.br',
        ]);

        Password::shouldReceive('sendResetLink')
            ->once()
            ->andReturn(Password::INVALID_USER);

        $this->postJson('/api/auth/forgot-password', [
            'email' => $user->email,
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'Não foi possível enviar o e-mail de recuperação.',
            ]);
    });
});

describe('POST /api/auth/reset-password', function () {
    it('valida campos obrigatórios e confirmação de senha com 422', function () {
        $this->postJson('/api/auth/reset-password', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token', 'email', 'password']);

        $this->postJson('/api/auth/reset-password', [
            'token' => 'algum-token',
            'email' => 'usuario@ses.mt.gov.br',
            'password' => 'NovaSenha@123',
            'password_confirmation' => 'Diferente@123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    });

    it('redefine a senha do usuário quando token e dados são válidos', function () {
        $user = User::factory()->create([
            'email' => 'usuario@ses.mt.gov.br',
            'password' => Hash::make('SenhaAntiga@123'),
        ]);

        $token = Password::broker()->createToken($user);
        $novaSenha = 'NovaSenha@123';

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => $novaSenha,
            'password_confirmation' => $novaSenha,
        ])
            ->assertOk()
            ->assertJson([
                'message' => 'Sua senha foi redefinida com sucesso!',
            ]);

        $user->refresh();
        expect(Hash::check($novaSenha, $user->password))->toBeTrue();
    });

    it('retorna 400 quando o token é inválido ou expirado', function () {
        $user = User::factory()->create([
            'email' => 'usuario@ses.mt.gov.br',
        ]);

        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-invalido',
            'email' => $user->email,
            'password' => 'NovaSenha@123',
            'password_confirmation' => 'NovaSenha@123',
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'Token inválido, expirado ou e-mail incorreto.',
            ]);
    });
});
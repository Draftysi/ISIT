<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Events;
use App\Models\UserRepository;

final class AuthController
{
    // POST /api/login
    public function login(): void
    {
        $input = json_input();

        $email = $input['email'] ?? null;
        $password = $input['password'] ?? null;

        if (
            !is_string($email) ||
            !is_string($password) ||
            trim($email) === '' ||
            $password === ''
        ) {
            Events::log('login_failed','Некорректные данные входа',['email'=>is_string($email)&&filter_var($email,FILTER_VALIDATE_EMAIL)?$email:null,'reason'=>'invalid_input']);
            json_error('Укажите почту и пароль', 422);
        }

        $users = new UserRepository();
        $user = $users->findByEmail(trim($email));

        if (
            $user === null ||
            !password_verify($password, $user['password_hash'])
        ) {
            Events::log('login_failed','Неудачный вход',['email'=>filter_var(trim($email),FILTER_VALIDATE_EMAIL)?trim($email):null,'reason'=>$user===null?'unknown_email':'wrong_password'],userId:$user===null?null:(int)$user['id']);
            json_error('Неверная почта или пароль', 401);
        }

        $token = Auth::issue((int) $user['id']);

        Events::log('login','Успешный вход',['email'=>$user['email'],'role'=>$user['role']],userId:(int)$user['id']);

        unset($user['password_hash']);

        json_response([
            'token' => $token,
            'user' => $user,
        ]);
    }

    // GET /api/me
    public function me(): void
    {
        $token = $this->getToken();
        $user = Auth::user($token);

        if ($user === null) {
            json_error('Требуется авторизация', 401);
        }

        json_response(['data' => $user]);
    }

    // POST /api/logout
    public function logout(): void
    {
        $token = $this->getToken();

        if (Auth::user($token) === null) {
            json_error('Требуется авторизация', 401);
        }

        $actor=(int)AUTH_USER['id'];
        Auth::revoke($token);
        Events::log('logout','Выход из системы',userId:$actor);

        no_content();
    }

    // Получить токен из заголовка запроса.
    private function getToken(): string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!preg_match('/^Bearer ([a-f0-9]{64})$/i', $header, $matches)) {
            json_error('Требуется авторизация', 401);
        }

        return $matches[1];
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserTokenModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class AuthController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const SESSION_TOKEN_TTL  = 24 * 60 * 60;
    private const REMEMBER_TOKEN_TTL = 30 * 24 * 60 * 60;

    public function register(): ResponseInterface
    {
        $payload = $this->payload();
        $email = strtolower(trim((string) ($payload['email'] ?? '')));

        if (! $this->validateData($payload, [
            'email' => 'required|valid_email|max_length[255]|is_unique[users.email]',
            'password' => 'required|min_length[8]|max_length[255]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $role = (new RoleModel())->findByName('user');

        if ($role === null) {
            return $this->failServerError('Default role not found');
        }

        $userModel = new UserModel();
        $userModel->insert([
            'email'       => $email,
            'password'    => password_hash((string) $payload['password'], PASSWORD_DEFAULT),
            'role_id'     => $role['id'],
            'provider'    => 'local',
            'provider_id' => null,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        $this->assignBetaSubscriptionIfActive((int) $userModel->insertID());

        return $this->respondCreated([
            'message' => 'User created',
        ]);
    }

    public function login(): ResponseInterface
    {
        $payload = $this->payload();
        $email = strtolower(trim((string) ($payload['email'] ?? '')));

        if (! $this->validateData($payload, [
            'email' => 'required|valid_email|max_length[255]',
            'password' => 'required|min_length[8]|max_length[255]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $userModel = new UserModel();
        $user = $userModel->findByEmail($email);

        if ($user === null || ! password_verify((string) $payload['password'], (string) $user['password'])) {
            return $this->failUnauthorized('Invalid credentials');
        }

        $token = $this->issueToken((int) $user['id'], $this->rememberRequested($payload));

        $userWithRole = $userModel->findWithRole((int) $user['id']);
        $access = service('access')->getAccessState($userWithRole ?? $user);

        return $this->respond([
            'token' => $token,
            'user' => $userWithRole ?? $user,
            'access' => $access,
        ]);
    }

    public function logout(): ResponseInterface
    {
        $token = $this->bearerToken();

        if ($token !== null) {
            (new UserTokenModel())->where('token', $token)->delete();
        }

        return $this->respond([
            'message' => 'Logged out',
        ]);
    }

    public function me(): ResponseInterface
    {
        $user = $this->request->user;

        if ($user === null) {
            return $this->failUnauthorized('Unauthorized');
        }

        return $this->respond([
            'user' => $user,
            'access' => service('access')->getAccessState($user),
        ]);
    }

    public function googleAuth(): ResponseInterface
    {
        $payload    = $this->payload();
        $credential = trim((string) ($payload['credential'] ?? ''));

        if ($credential === '') {
            return $this->failValidationErrors(['credential' => 'Required']);
        }

        $clientId = trim((string) getenv('GOOGLE_CLIENT_ID'));

        if ($clientId === '') {
            return $this->failServerError('Google login not configured');
        }

        $client = \Config\Services::curlrequest();

        try {
            $googleResponse = $client->get(
                'https://oauth2.googleapis.com/tokeninfo',
                ['query' => ['id_token' => $credential], 'http_errors' => false]
            );
        } catch (\Exception) {
            return $this->failServerError('Failed to verify Google credential');
        }

        if ($googleResponse->getStatusCode() !== 200) {
            return $this->failUnauthorized('Invalid Google credential');
        }

        $googleUser = json_decode($googleResponse->getBody(), true);

        if (($googleUser['aud'] ?? '') !== $clientId) {
            return $this->failUnauthorized('Token audience mismatch');
        }

        if (($googleUser['email_verified'] ?? '') !== 'true') {
            return $this->failUnauthorized('Google email not verified');
        }

        $googleId = (string) ($googleUser['sub'] ?? '');
        $email    = strtolower(trim((string) ($googleUser['email'] ?? '')));

        if ($googleId === '' || $email === '') {
            return $this->failServerError('Incomplete Google user data');
        }

        $userModel = new UserModel();

        // Look up by Google provider_id first, then by email
        $user = $userModel
            ->where('provider', 'google')
            ->where('provider_id', $googleId)
            ->first();

        if ($user === null) {
            $user = $userModel->findByEmail($email);

            if ($user !== null) {
                // Link Google to existing account
                $userModel->update($user['id'], [
                    'provider'    => 'google',
                    'provider_id' => $googleId,
                ]);
            } else {
                // New user via Google
                $role = (new RoleModel())->findByName('user');

                if ($role === null) {
                    return $this->failServerError('Default role not found');
                }

                $userModel->insert([
                    'email'       => $email,
                    'password'    => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    'role_id'     => $role['id'],
                    'provider'    => 'google',
                    'provider_id' => $googleId,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);

                $newUserId = (int) $userModel->insertID();
                $this->assignBetaSubscriptionIfActive($newUserId);
                $user = $userModel->find($newUserId);
            }
        }

        if ($user === null) {
            return $this->failServerError('Failed to resolve user');
        }

        $token = $this->issueToken((int) $user['id'], $this->rememberRequested($payload));

        $userWithRole = $userModel->findWithRole((int) $user['id']);
        $access       = service('access')->getAccessState($userWithRole ?? $user);

        return $this->respond([
            'token'  => $token,
            'user'   => $userWithRole ?? $user,
            'access' => $access,
        ]);
    }

    private function assignBetaSubscriptionIfActive(int $userId): void
    {
        $db      = \Config\Database::connect();
        $setting = $db->table('app_settings')->where('key', 'beta_end_date')->get()->getRowArray();

        if (!$setting || empty($setting['value'])) {
            return;
        }

        $betaEndDate = $setting['value'];

        if (date('Y-m-d') > $betaEndDate) {
            return;
        }

        $plan = $db->table('subscription_plans')->where('name', 'beta')->where('is_active', 1)->get()->getRowArray();

        if (!$plan) {
            return;
        }

        $db->table('user_subscriptions')->insert([
            'user_id'    => $userId,
            'plan_id'    => $plan['id'],
            'start_date' => date('Y-m-d H:i:s'),
            'end_date'   => $betaEndDate . ' 23:59:59',
            'status'     => 'active',
        ]);
    }

    private function issueToken(int $userId, bool $remember): string
    {
        $token = bin2hex(random_bytes(64));
        $ttl   = $remember ? self::REMEMBER_TOKEN_TTL : self::SESSION_TOKEN_TTL;

        (new UserTokenModel())->insert([
            'user_id'    => $userId,
            'token'      => $token,
            'expires_at' => date('Y-m-d H:i:s', time() + $ttl),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $token;
    }

    private function rememberRequested(array $payload): bool
    {
        return filter_var($payload['remember'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        if (is_array($json)) {
            return $json;
        }

        $raw = $this->request->getRawInput();

        return is_array($raw) ? $raw : [];
    }

    private function bearerToken(): ?string
    {
        $header = $this->request->getHeaderLine('Authorization');

        if ($header === '' || ! preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return null;
        }

        return trim($matches[1]);
    }
}

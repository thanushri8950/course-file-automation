<?php

class SupabaseApiException extends RuntimeException
{
    /** @var int */
    private $httpStatus;
    /** @var string */
    private $pgCode;
    /** @var array|null */
    private $payload;

    public function __construct($message, $httpStatus = 500, $pgCode = '', $payload = null)
    {
        parent::__construct((string)$message, (int)$httpStatus);
        $this->httpStatus = (int)$httpStatus;
        $this->pgCode = (string)$pgCode;
        $this->payload = is_array($payload) ? $payload : null;
    }

    public function getHttpStatus()
    {
        return $this->httpStatus;
    }

    public function getPgCode()
    {
        return $this->pgCode;
    }

    public function getPayload()
    {
        return $this->payload;
    }

    public function isUniqueViolation()
    {
        return $this->pgCode === '23505' || $this->httpStatus === 409;
    }
}

final class SupabaseClient
{
    /** @var string */
    private $url;
    /** @var string */
    private $publishableKey;

    public function __construct($url, $publishableKey)
    {
        $this->url = rtrim((string)$url, '/');
        $this->publishableKey = trim((string)$publishableKey);
        if ($this->url === '' || $this->publishableKey === '') {
            throw new RuntimeException('Supabase URL and publishable key must be configured.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required for Supabase requests.');
        }
    }

    public static function loadEnvFile($envPath)
    {
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));
            if ($key === '') {
                continue;
            }
            if ((strlen($val) >= 2) && (($val[0] === '"' && $val[strlen($val) - 1] === '"') || ($val[0] === "'" && $val[strlen($val) - 1] === "'"))) {
                $val = substr($val, 1, -1);
            }
            if (getenv($key) === false || getenv($key) === '') {
                putenv($key . '=' . $val);
                $_ENV[$key] = $val;
            }
        }
    }

    public static function fromEnv()
    {
        self::loadEnvFile(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
        $url = getenv('SUPABASE_URL');
        $key = getenv('SUPABASE_PUBLISHABLE_KEY');
        if ($key === false || trim($key) === '') {
            $key = getenv('SUPABASE_ANON_KEY');
        }
        if ($url === false || trim($url) === '' || $key === false || trim($key) === '') {
            throw new RuntimeException('SUPABASE_URL and SUPABASE_PUBLISHABLE_KEY are missing from environment or .env.');
        }
        return new self($url, $key);
    }

    public function getUrl()
    {
        return $this->url;
    }

    public function getPublishableKey()
    {
        return $this->publishableKey;
    }

    private function encodeStoragePath($objectPath)
    {
        $parts = explode('/', ltrim((string)$objectPath, '/'));
        $encoded = array();
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $encoded[] = rawurlencode($part);
        }
        return implode('/', $encoded);
    }

    private function parseHeaders($rawHeaders)
    {
        $headers = array();
        foreach (explode("\r\n", (string)$rawHeaders) as $line) {
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $colon)));
            $value = trim(substr($line, $colon + 1));
            $headers[$name] = $value;
        }
        return $headers;
    }

    private function rawRequest($method, $fullUrl, array $headers = array(), $body = null, $timeout = 30)
    {
        $ch = curl_init($fullUrl);
        $requestHeaders = array_merge(array('apikey: ' . $this->publishableKey), $headers);
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => (int)$timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        );
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new SupabaseApiException('Network error communicating with Supabase: ' . $err, 503);
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $rawHeaders = substr($raw, 0, $headerSize);
        $respBody = substr($raw, $headerSize);
        return array(
            'status' => $status,
            'headers' => $this->parseHeaders($rawHeaders),
            'body' => $respBody,
        );
    }

    private function refreshSessionIfPossible()
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['sb_refresh_token'])) {
            return null;
        }
        $refreshToken = (string)$_SESSION['sb_refresh_token'];
        $res = $this->rawRequest(
            'POST',
            $this->url . '/auth/v1/token?grant_type=refresh_token',
            array('Content-Type: application/json'),
            json_encode(array('refresh_token' => $refreshToken))
        );
        if ($res['status'] < 200 || $res['status'] >= 300) {
            return null;
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data) || empty($data['access_token'])) {
            return null;
        }
        $_SESSION['sb_access_token'] = $data['access_token'];
        if (!empty($data['refresh_token'])) {
            $_SESSION['sb_refresh_token'] = $data['refresh_token'];
        }
        if (!empty($data['expires_at'])) {
            $_SESSION['sb_expires_at'] = (int)$data['expires_at'];
        }
        return (string)$data['access_token'];
    }

    private function requestWithAuth($method, $fullUrl, $token, array $headers = array(), $body = null, $timeout = 30)
    {
        $effectiveToken = ($token !== null && $token !== '')
            ? (string)$token
            : ((session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['sb_access_token'])) ? (string)$_SESSION['sb_access_token'] : '');

        $buildHeaders = function ($tok) use ($headers) {
            $h = $headers;
            if ($tok !== '') {
                $h[] = 'Authorization: Bearer ' . $tok;
            }
            return $h;
        };

        $res = $this->rawRequest($method, $fullUrl, $buildHeaders($effectiveToken), $body, $timeout);
        if ($res['status'] === 401 && ($token === null || $token === '')) {
            $newToken = $this->refreshSessionIfPossible();
            if ($newToken !== null && $newToken !== '') {
                $res = $this->rawRequest($method, $fullUrl, $buildHeaders($newToken), $body, $timeout);
            }
        }
        return $res;
    }

    private function decodeJsonOrThrow(array $res, $defaultMessage = 'Supabase request failed.')
    {
        $decoded = json_decode($res['body'], true);
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return is_array($decoded) ? $decoded : array();
        }
        $msg = $defaultMessage;
        $pgCode = '';
        if (is_array($decoded)) {
            if (!empty($decoded['message'])) {
                $msg = (string)$decoded['message'];
            } elseif (!empty($decoded['error_description'])) {
                $msg = (string)$decoded['error_description'];
            } elseif (!empty($decoded['msg'])) {
                $msg = (string)$decoded['msg'];
            } elseif (!empty($decoded['error'])) {
                $msg = (string)$decoded['error'];
            }
            if (!empty($decoded['code'])) {
                $pgCode = (string)$decoded['code'];
            }
        } elseif (trim((string)$res['body']) !== '') {
            $msg = trim((string)$res['body']);
        }
        throw new SupabaseApiException($msg, $res['status'], $pgCode, is_array($decoded) ? $decoded : null);
    }

    // ---- Auth & Edge Functions ----

    public function loginWithPassword($identifier, $password)
    {
        $res = $this->rawRequest(
            'POST',
            $this->url . '/functions/v1/auth-login',
            array('Content-Type: application/json'),
            json_encode(array('identifier' => (string)$identifier, 'password' => (string)$password))
        );
        return $this->decodeJsonOrThrow($res, 'Invalid login credentials.');
    }

    public function logout($token)
    {
        if ($token === '') {
            return;
        }
        $this->rawRequest(
            'POST',
            $this->url . '/auth/v1/logout',
            array('Authorization: Bearer ' . $token, 'Content-Type: application/json'),
            '{}'
        );
    }

    public function updateOwnPassword($token, $newPassword)
    {
        $res = $this->requestWithAuth(
            'PUT',
            $this->url . '/auth/v1/user',
            $token,
            array('Content-Type: application/json'),
            json_encode(array('password' => (string)$newPassword))
        );
        return $this->decodeJsonOrThrow($res, 'Could not update password.');
    }

    public function requestPasswordReset($email)
    {
        $res = $this->rawRequest(
            'POST',
            $this->url . '/auth/v1/recover',
            array('Content-Type: application/json'),
            json_encode(array('email' => (string)$email))
        );
        return $this->decodeJsonOrThrow($res, 'Could not send password recovery email.');
    }

    public function adminCreateUser($usertype, $username, $name, $email, $password = 'password', $token = null)
    {
        $res = $this->requestWithAuth(
            'POST',
            $this->url . '/functions/v1/admin-users',
            $token,
            array('Content-Type: application/json'),
            json_encode(array(
                'action' => 'create',
                'usertype' => (string)$usertype,
                'username' => (string)$username,
                'name' => (string)$name,
                'email' => (string)$email,
                'password' => (string)$password,
            ))
        );
        return $this->decodeJsonOrThrow($res, 'Could not create user.');
    }

    public function adminResetPassword($userid, $newPassword, $token = null)
    {
        $res = $this->requestWithAuth(
            'POST',
            $this->url . '/functions/v1/admin-users',
            $token,
            array('Content-Type: application/json'),
            json_encode(array(
                'action' => 'reset_password',
                'userid' => (int)$userid,
                'password' => (string)$newPassword,
            ))
        );
        return $this->decodeJsonOrThrow($res, 'Could not reset user password.');
    }

    // ---- PostgREST ----

    private function buildQueryString(array $query)
    {
        if (!$query) {
            return '';
        }
        $parts = array();
        foreach ($query as $k => $v) {
            if ($v === null) {
                continue;
            }
            $parts[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
        }
        return $parts ? ('?' . implode('&', $parts)) : '';
    }

    public function select($table, array $query = array(), $token = null)
    {
        $url = $this->url . '/rest/v1/' . rawurlencode($table) . $this->buildQueryString($query);
        $res = $this->requestWithAuth('GET', $url, $token, array('Accept: application/json'));
        return $this->decodeJsonOrThrow($res, 'Database query failed.');
    }

    public function selectOne($table, array $query = array(), $token = null)
    {
        $query['limit'] = 1;
        $rows = $this->select($table, $query, $token);
        return isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }

    public function count($table, array $query = array(), $token = null)
    {
        $query['select'] = isset($query['select']) ? $query['select'] : '*';
        $url = $this->url . '/rest/v1/' . rawurlencode($table) . $this->buildQueryString($query);
        $res = $this->requestWithAuth(
            'GET',
            $url,
            $token,
            array('Accept: application/json', 'Prefer: count=exact', 'Range: 0-0')
        );
        if ($res['status'] < 200 || $res['status'] >= 300) {
            $this->decodeJsonOrThrow($res, 'Database count failed.');
        }
        if (!empty($res['headers']['content-range']) && preg_match('/\/(\d+)$/', $res['headers']['content-range'], $m)) {
            return (int)$m[1];
        }
        $rows = json_decode($res['body'], true);
        return is_array($rows) ? count($rows) : 0;
    }

    public function insert($table, array $data, array $options = array(), $token = null)
    {
        $query = array();
        $prefer = array('return=representation');
        if (!empty($options['upsert'])) {
            $prefer[] = 'resolution=merge-duplicates';
            if (!empty($options['on_conflict'])) {
                $query['on_conflict'] = (string)$options['on_conflict'];
            }
        }
        $url = $this->url . '/rest/v1/' . rawurlencode($table) . $this->buildQueryString($query);
        $res = $this->requestWithAuth(
            'POST',
            $url,
            $token,
            array(
                'Content-Type: application/json',
                'Accept: application/json',
                'Prefer: ' . implode(',', $prefer),
            ),
            json_encode($data)
        );
        return $this->decodeJsonOrThrow($res, 'Database insert failed.');
    }

    public function update($table, array $filters, array $data, $token = null)
    {
        $url = $this->url . '/rest/v1/' . rawurlencode($table) . $this->buildQueryString($filters);
        $res = $this->requestWithAuth(
            'PATCH',
            $url,
            $token,
            array(
                'Content-Type: application/json',
                'Accept: application/json',
                'Prefer: return=representation',
            ),
            json_encode($data)
        );
        return $this->decodeJsonOrThrow($res, 'Database update failed.');
    }

    public function delete($table, array $filters, $token = null)
    {
        $url = $this->url . '/rest/v1/' . rawurlencode($table) . $this->buildQueryString($filters);
        $res = $this->requestWithAuth(
            'DELETE',
            $url,
            $token,
            array(
                'Accept: application/json',
                'Prefer: return=representation',
            )
        );
        return $this->decodeJsonOrThrow($res, 'Database delete failed.');
    }

    public function rpc($functionName, array $params = array(), $token = null)
    {
        $url = $this->url . '/rest/v1/rpc/' . rawurlencode($functionName);
        $payload = empty($params) ? '{}' : json_encode($params);
        $res = $this->requestWithAuth(
            'POST',
            $url,
            $token,
            array('Content-Type: application/json', 'Accept: application/json'),
            $payload,
            60
        );
        if ($res['status'] >= 200 && $res['status'] < 300) {
            if (trim((string)$res['body']) === '') {
                return null;
            }
            return json_decode($res['body'], true);
        }
        return $this->decodeJsonOrThrow($res, 'Database RPC failed.');
    }

    // ---- Supabase Storage ----

    public function storageUpload($bucket, $objectPath, $sourceFileOrBytes, $contentType = 'application/octet-stream', $upsert = true, $token = null, $isRawBytes = false)
    {
        $bytes = $isRawBytes ? (string)$sourceFileOrBytes : @file_get_contents($sourceFileOrBytes);
        if ($bytes === false) {
            throw new RuntimeException('Could not read file contents for upload.');
        }
        $encoded = $this->encodeStoragePath($objectPath);
        $url = $this->url . '/storage/v1/object/' . rawurlencode($bucket) . '/' . $encoded;
        $res = $this->requestWithAuth(
            'POST',
            $url,
            $token,
            array(
                'Content-Type: ' . $contentType,
                'x-upsert: ' . ($upsert ? 'true' : 'false'),
            ),
            $bytes,
            60
        );
        return $this->decodeJsonOrThrow($res, 'Storage upload failed.');
    }

    public function storageDownload($bucket, $objectPath, $token = null)
    {
        $encoded = $this->encodeStoragePath($objectPath);
        $url = $this->url . '/storage/v1/object/authenticated/' . rawurlencode($bucket) . '/' . $encoded;
        $res = $this->requestWithAuth('GET', $url, $token, array(), null, 60);
        if ($res['status'] < 200 || $res['status'] >= 300) {
            $this->decodeJsonOrThrow($res, 'Storage download failed.');
        }
        return array(
            'body' => $res['body'],
            'content_type' => isset($res['headers']['content-type']) ? $res['headers']['content-type'] : 'application/octet-stream',
            'content_length' => strlen($res['body']),
        );
    }

    public function storageDelete($bucket, $objectPath, $token = null)
    {
        $url = $this->url . '/storage/v1/object/' . rawurlencode($bucket);
        $res = $this->requestWithAuth(
            'DELETE',
            $url,
            $token,
            array('Content-Type: application/json'),
            json_encode(array('prefixes' => array(ltrim((string)$objectPath, '/'))))
        );
        return $this->decodeJsonOrThrow($res, 'Storage delete failed.');
    }

    public function storageCreateSignedUrl($bucket, $objectPath, $expiresIn = 120, $token = null)
    {
        $encoded = $this->encodeStoragePath($objectPath);
        $url = $this->url . '/storage/v1/object/sign/' . rawurlencode($bucket) . '/' . $encoded;
        $res = $this->requestWithAuth(
            'POST',
            $url,
            $token,
            array('Content-Type: application/json'),
            json_encode(array('expiresIn' => (int)$expiresIn))
        );
        $data = $this->decodeJsonOrThrow($res, 'Could not create signed download URL.');
        if (!empty($data['signedURL'])) {
            $signed = (string)$data['signedURL'];
            if (strpos($signed, 'http') !== 0) {
                $signed = $this->url . '/storage/v1' . (strpos($signed, '/') === 0 ? '' : '/') . $signed;
            }
            return $signed;
        }
        throw new SupabaseApiException('Signed URL missing from storage response.', 500);
    }
}

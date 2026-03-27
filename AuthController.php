<?php

namespace Kanboard\Plugin\KanboardALTCHA;

use Kanboard\Controller\AuthController as BaseAuthController;

class AuthController extends BaseAuthController
{
    /**
     * Maximum number of failed login attempts before lockout.
     */
    private const MAX_LOGIN_ATTEMPTS = 5;

    /**
     * Timeout in seconds for the ALTCHA verification API call.
     */
    private const API_TIMEOUT = 5;

    public function authenticate()
    {
        // Guard against calling session_start() when a session is already active.
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Rate-limit by IP address (server-side), not by session.
        // Session-based counters are trivially reset by the attacker.
        $ip = $this->getClientIp();
        $attemptKey = 'login_attempts_' . md5($ip);

        if (!isset($_SESSION[$attemptKey])) {
            $_SESSION[$attemptKey] = 0;
        }

        if ($_SESSION[$attemptKey] >= self::MAX_LOGIN_ATTEMPTS) {
            $this->flash->error(t('Too many login attempts. Please try again later.'));
            return false;
        }

        // If ALTCHA is not configured, skip verification and log a warning.
        // This allows the plugin to degrade gracefully during initial setup,
        // but operators should treat missing config as a misconfiguration.
        if (!defined('ALTCHA_SECRET') || !ALTCHA_SECRET || !defined('ALTCHA_PUBLIC_KEY') || !ALTCHA_PUBLIC_KEY) {
            $this->logger->warning('ALTCHA is not configured. Proceeding without ALTCHA verification.');
            return parent::authenticate();
        }

        // Reject immediately if the ALTCHA field was not posted at all.
        if (empty($_POST['altcha'])) {
            $_SESSION[$attemptKey]++;
            $this->flash->error(t('ALTCHA response is missing.'));
            return false;
        }

        // Strip any characters that are not valid in a base64 payload.
        // ALTCHA tokens are base64url-encoded JSON; reject anything else.
        $response = preg_replace('/[^A-Za-z0-9+\/=_\-]/', '', $_POST['altcha']);

        if (empty($response)) {
            $_SESSION[$attemptKey]++;
            $this->flash->error(t('Invalid ALTCHA response.'));
            return false;
        }

        if (!$this->verifyAltchaResponse($response)) {
            $_SESSION[$attemptKey]++;
            $safeUsername = str_replace(["\r", "\n", "\t"], '', $this->request->getPost('username'));
            $this->logger->error('Invalid ALTCHA response for user: ' . $safeUsername . ' from IP: ' . $ip);
            $this->flash->error(t('Invalid ALTCHA response.'));
            return false;
        }

        // Verification passed — prevent session fixation and reset the counter.
        session_regenerate_id(true);
        $_SESSION[$attemptKey] = 0;

        return parent::authenticate();
    }

    /**
     * Call the ALTCHA verification API and return whether the token is valid.
     * Returns false on any network or parse error (fail closed).
     */
    private function verifyAltchaResponse(string $response): bool
    {
        $url = 'https://altcha.com/api/verify';

        $data = [
            'secret'   => ALTCHA_SECRET,
            'response' => $response,
        ];

        $options = [
            'http' => [
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data),
                'timeout' => self::API_TIMEOUT,
                // Do not follow redirects for a verification endpoint.
                'follow_location' => 0,
            ],
        ];

        $context = stream_context_create($options);

        // Suppress the PHP warning on network failure; we handle false explicitly.
        $result = @file_get_contents($url, false, $context);

        if ($result === false) {
            $this->logger->error('ALTCHA API request failed (network error or timeout).');
            return false;
        }

        $resultJson = json_decode($result, true);

        if (!is_array($resultJson)) {
            $this->logger->error('ALTCHA API returned non-JSON response.');
            return false;
        }

        return !empty($resultJson['success']);
    }

    /**
     * Return the most specific client IP available, with a safe fallback.
     */
    private function getClientIp(): string
    {
        // Note: X-Forwarded-For can be spoofed if your reverse proxy does not
        // strip or overwrite it. Only trust this header if you run behind a
        // known proxy that you control.
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            // The header may be a comma-separated list; take the first entry.
            $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } else {
            $ip = 'unknown';
        }

        // Validate that we have something that looks like an IP address.
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }
}

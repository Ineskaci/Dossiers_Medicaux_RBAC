<?php
/**
 * includes/csrf.php
 * Génération et vérification de jetons CSRF basés sur la session.
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_verify(?string $token = null): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $provided = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sessionToken) && $sessionToken !== ''
        && is_string($provided) && $provided !== ''
        && hash_equals($sessionToken, $provided);
}

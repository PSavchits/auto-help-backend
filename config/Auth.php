<?php
require_once 'Database.php';

function checkApiKey($providedKey)
{
    return getUserIdByApiKey($providedKey) !== false;
}

function getUserIdByApiKey($providedKey)
{
    if (empty($providedKey)) {
        return false;
    }

    try {
        $database = new Database();
        $conn = $database->getConnection();

        $stmt = $conn->prepare("SELECT id, api_key, user_id FROM api_keys WHERE is_active = 1");
        $stmt->execute();
        $apiKeys = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $conn = null;

        foreach ($apiKeys as $apiKeyRecord) {
            if (password_verify($providedKey, $apiKeyRecord['api_key'])) {
                return (int)$apiKeyRecord['user_id'];
            }
        }

        return false;

    } catch (Exception $e) {
        error_log("Auth error: " . $e->getMessage());
        return false;
    }
}

function createApiKeyForUser($userId)
{
    $token = bin2hex(random_bytes(24));
    $hash = password_hash($token, PASSWORD_BCRYPT);

    $database = new Database();
    $conn = $database->getConnection();

    $stmt = $conn->prepare("INSERT INTO api_keys (user_id, api_key, is_active) VALUES (:user_id, :api_key, 1)");
    $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindParam(':api_key', $hash, PDO::PARAM_STR);
    $stmt->execute();

    return $token;
}

function getBearerTokenFromHeaders($headers)
{
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    if (strpos($auth, 'Bearer ') === 0) {
        return substr($auth, 7);
    }
    return '';
}

if (!function_exists('getallheaders')) {
    function getallheaders()
    {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $key = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $headers[$key] = $value;
            }
        }
        return $headers;
    }
}

function requireAuthAndGetUserId()
{
    $headers = getallheaders();
    $token = getBearerTokenFromHeaders($headers);
    if (!$token) {
        $token = $headers['X-API-Key'] ?? '';
    }
    $userId = getUserIdByApiKey($token);
    if ($userId === false) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    return $userId;
}

?>
<?php
require_once __DIR__ . '/vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class ClerkAuth
{
    // String Public Key PEM dari Clerk Dashboard
private static string $publicKey = <<<EOD
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAvz2MG82f2J20ImAUgof+
tScTOUUD/KyYlvRbO13sn+hzn3UIWzFGAWzO3BQKW0GsQunaH/NfyoBkV8U9GFJR
aWDXrEsSvQGAzK33vlCAkZ7qIGIF6Hts2uRk+8sndQJJMON9UzMqTFFUS4r2qckH
uJDGh64rsd+KLMGeSyklP74j1529Ie+SzXd8gTEFsHiRP8DAb//3389g54DdHIWm
7fHhQnOCIGedoehyteFT7+HcLgIIFABsndye646o7+3Fbet5iQ8YRzMVi0Y1dW6T
THExc4Egou4VAvSsszV81XCcBwbdW4MMzo4NMLHa6xmEk0HnllLV6ChPUFubX0tt
YQIDAQAB
-----END PUBLIC KEY-----
EOD;

    /**
     * Memverifikasi token JWT dari header Authorization.
     * Mengembalikan object payload decoded jika sukses.
     * Menghentikan script dan return HTTP 401 jika gagal.
     */
    public static function authenticate(): stdClass
    {
        // 1. Set Header CORS & Content-Type
        header("Access-Control-Allow-Origin: *");
        header("Access-Control-Allow-Headers: Authorization, Content-Type");
        header("Content-Type: application/json");

        // Tangani CORS Preflight Request dari Axios
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        // 2. Tangkap Header Authorization
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] 
                   ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] 
                   ?? $_SERVER['HTTP_X_AUTHORIZATION'] 
                   ?? null;

        // Jika tidak ada header Authorization atau format bukan 'Bearer <token>'
        if (!$authHeader || !preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            self::sendError(401, 'Authorization token tidak ditemukan');
            exit;
        }

        $jwt = $matches[1];

        try {
            // 3. Verifikasi & Decode JWT menggunakan Public Key (Algoritma RS256)
            $decodedPayload = JWT::decode($jwt, new Key(self::$publicKey, 'RS256'));

            return $decodedPayload;

        } catch (Exception $e) {
            // Token kedaluwarsa, tidak valid, atau signature mismatch
            self::sendError(401, 'Token tidak valid atau telah kedaluwarsa', $e->getMessage());
        }
    }

    /**
     * Helper untuk mengirimkan response error JSON dan menghentikan eksekusi
     */
    private static function sendError(int $statusCode, string $message, ?string $details = null): void
    {
        http_response_code($statusCode);
        $response = [
            'status' => 'error',
            'message' => $message
        ];

        if ($details) {
            $response['details'] = $details;
        }

        echo json_encode($response);
        exit; // Menghentikan eksekusi skrip PHP selanjutnya
    }
}

?>
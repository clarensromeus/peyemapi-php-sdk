<?php

namespace Peyem\Sdk;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use Peyem\Sdk\Exceptions\PeyemException;

class Client
{
    private GuzzleClient $httpClient;
    private string $secretKey;
    private string $apiUrl;

    public function __construct(
        string $secretKey,
        ?string $apiUrl = null,
        ?GuzzleClient $httpClient = null
    ) {
        $this->secretKey = $secretKey;
        $this->apiUrl = $apiUrl ?? getenv('PEYEM_API_URL') ?: 'https://fyxmoljbnionrylsmfoo.supabase.co/functions/v1/bazik-api';
        $this->httpClient = $httpClient ?? new GuzzleClient([
            'base_uri' => rtrim($this->apiUrl, '/') . '/',
            'headers' => [
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ]
        ]);
    }

    /**
     * Create a payment
     *
     * @param array $options
     * @return array
     * @throws PeyemException
     */
    public function createPayment(array $options): array
    {
        return $this->request('POST', 'pay', [
            'json' => [
                'amount'      => $options['amount'],
                'referenceId' => $options['referenceId'],
                'description' => $options['description'] ?? 'Paiement commande',
                'returnUrl'   => $options['returnUrl'],
            ]
        ]);
    }

    /**
     * Check payment status
     *
     * @param string $referenceId
     * @return array
     * @throws PeyemException
     */
    public function checkStatus(string $referenceId): array
    {
        return $this->request('GET', 'status', [
            'query' => ['referenceId' => $referenceId]
        ]);
    }

    /**
     * Get account balance
     *
     * @return array
     * @throws PeyemException
     */
    public function getBalance(): array
    {
        return $this->request('GET', 'balance');
    }

    /**
     * Verify webhook signature
     *
     * @param string $payload Raw request body
     * @param string $signature Signature header (X-Webhook-Signature)
     * @param string $webhookSecret
     * @return bool
     */
    public static function verifyWebhookSignature(string $payload, string $signature, string $webhookSecret): bool
    {
        $expected = hash_hmac('sha256', $payload, $webhookSecret);
        return hash_equals($expected, $signature);
    }

    /**
     * Internal request handler
     *
     * @param string $method
     * @param string $path
     * @param array $options
     * @return array
     * @throws PeyemException
     */
    private function request(string $method, string $path, array $options = []): array
    {
        try {
            $response = $this->httpClient->request($method, $path, $options);
            $body = json_decode($response->getBody()->getContents(), true);

            if ($response->getStatusCode() >= 400) {
                throw new PeyemException($body['message'] ?? 'API request failed', $response->getStatusCode());
            }

            return $body;
        } catch (GuzzleException $e) {
            throw new PeyemException($e->getMessage(), $e->getCode(), $e);
        }
    }
}

<?php

namespace Peyem\Sdk\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Peyem\Sdk\Client;
use Peyem\Sdk\Exceptions\PeyemException;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    private array $container = [];

    private function getMockClient(array $responses): Client
    {
        $mock = new MockHandler($responses);
        $this->container = [];
        $history = Middleware::history($this->container);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $guzzleClient = new GuzzleClient(['handler' => $handlerStack]);
        return new Client('test_secret', null, $guzzleClient);
    }

    public function testCreatePayment(): void
    {
        $mockResponse = ['payment_url' => 'https://moncash.com/pay/123'];
        $client = $this->getMockClient([
            new Response(200, [], json_encode($mockResponse))
        ]);

        $options = [
            'amount' => 500,
            'referenceId' => 'REF-123',
            'returnUrl' => 'https://example.com/return'
        ];

        $result = $client->createPayment($options);

        $this->assertEquals($mockResponse, $result);
        $request = $this->container[0]['request'];
        $this->assertEquals('POST', $request->getMethod());
        $this->assertStringContainsString('pay', $request->getUri()->getPath());
        
        $body = json_decode($request->getBody()->getContents(), true);
        $this->assertEquals(500, $body['amount']);
        $this->assertEquals('REF-123', $body['referenceId']);
    }

    public function testCheckStatus(): void
    {
        $mockResponse = ['status' => 'completed', 'amount' => 500];
        $client = $this->getMockClient([
            new Response(200, [], json_encode($mockResponse))
        ]);

        $result = $client->checkStatus('REF-123');

        $this->assertEquals($mockResponse, $result);
        $request = $this->container[0]['request'];
        $this->assertEquals('GET', $request->getMethod());
        $this->assertStringContainsString('status', $request->getUri()->getPath());
        $this->assertStringContainsString('referenceId=REF-123', $request->getUri()->getQuery());
    }

    public function testGetBalance(): void
    {
        $mockResponse = ['balance' => 12500, 'currency' => 'HTG'];
        $client = $this->getMockClient([
            new Response(200, [], json_encode($mockResponse))
        ]);

        $result = $client->getBalance();

        $this->assertEquals($mockResponse, $result);
        $request = $this->container[0]['request'];
        $this->assertEquals('GET', $request->getMethod());
        $this->assertStringContainsString('balance', $request->getUri()->getPath());
    }

    public function testApiErrorThrowsException(): void
    {
        $client = $this->getMockClient([
            new Response(400, [], json_encode(['message' => 'Invalid reference']))
        ]);

        $this->expectException(PeyemException::class);
        $this->expectExceptionMessage('Invalid reference');

        $client->checkStatus('INVALID');
    }

    public function testVerifyWebhookSignature(): void
    {
        $payload = json_encode(['event' => 'payment.completed']);
        $secret = 'whsec_test';
        $signature = hash_hmac('sha256', $payload, $secret);

        $isValid = Client::verifyWebhookSignature($payload, $signature, $secret);
        $this->assertTrue($isValid);

        $isInvalid = Client::verifyWebhookSignature($payload, 'fake_sig', $secret);
        $this->assertFalse($isInvalid);
    }
}

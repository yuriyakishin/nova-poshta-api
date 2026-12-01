<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit;

use Yu\NovaPoshtaApi\Client;
use Yu\NovaPoshtaApi\Enum\PayerType;
use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Model\Parameters;
use Yu\NovaPoshtaApi\Test\TestCase;

final class ClientTest extends TestCase
{
    public function testRequestBodyShape(): void
    {
        $this->transport->addSuccess();
        $this->client->call('AddressGeneral', 'getCities', ['FindByString' => 'Київ', 'Limit' => 5]);

        $request = $this->transport->getRequests()[0];
        self::assertSame('POST', $request['method']);
        self::assertSame(Client::DEFAULT_URL, $request['url']);
        self::assertSame([
            'apiKey' => self::API_KEY,
            'modelName' => 'AddressGeneral',
            'calledMethod' => 'getCities',
            'methodProperties' => ['FindByString' => 'Київ', 'Limit' => '5'],
        ], $this->transport->getRequestPayload());
        self::assertStringContainsString('Київ', (string)$request['body'], 'unicode must not be escaped');
    }

    public function testEmptyPropertiesAreSentAsObject(): void
    {
        $this->transport->addSuccess();
        $this->client->call('Common', 'getCargoTypes');

        self::assertStringContainsString('"methodProperties":{}', (string)$this->transport->getRequests()[0]['body']);
    }

    public function testPropertiesAreEncoded(): void
    {
        $this->transport->addSuccess();
        $seat = new Parameters(['weight' => 1.0, 'volumetricWidth' => 10, 'unused' => null]);
        $this->client->call('InternetDocument', 'save', [
            'PayerType' => PayerType::Recipient,
            'DateTime' => new \DateTimeImmutable('2026-11-30'),
            'OptionsSeat' => [$seat],
            'Skip' => null,
        ]);

        self::assertSame([
            'PayerType' => 'Recipient',
            'DateTime' => '30.11.2026',
            'OptionsSeat' => [['weight' => '1', 'volumetricWidth' => '10']],
        ], $this->lastProperties());
    }

    public function testResponseIsNormalized(): void
    {
        $this->transport->addResponse(self::fixture('cities'));
        $response = $this->client->call('AddressGeneral', 'getCities');

        self::assertSame(2, $response->getTotalCount());
        self::assertSame('Біла Церква', $response->data[1]['Description']);
        self::assertNull($response->data[1]['DescriptionRu']);
        self::assertNull($response->data[1]['Area']);
    }

    public function testInfoAsEmptyListIsAccepted(): void
    {
        $this->transport->addResponse(self::fixture('counterparty_addresses_empty'));
        $response = $this->client->call('CounterpartyGeneral', 'getCounterpartyAddresses');

        self::assertSame([], $response->data);
        self::assertSame([], $response->info);
        self::assertNull($response->getTotalCount());
    }

    public function testSuccessFalseThrowsApiException(): void
    {
        $this->transport->addResponse(self::fixture('error'));

        try {
            $this->client->call('AddressGeneral', 'getCities');
            self::fail('ApiException expected');
        } catch (ApiException $e) {
            self::assertSame(['API key expired'], $e->getErrors());
            self::assertSame(['20000200068'], $e->getErrorCodes());
            self::assertSame('AddressGeneral', $e->getModelName());
            self::assertSame('getCities', $e->getCalledMethod());
            self::assertStringContainsString('API key expired', $e->getMessage());
        }
    }

    public function testErrorsAsCodeMap(): void
    {
        $this->transport->addResponse(self::fixture('error_map'));

        try {
            $this->client->call('InternetDocument', 'save');
            self::fail('ApiException expected');
        } catch (ApiException $e) {
            self::assertSame(['RecipientsPhone is invalid', 'Weight is invalid'], $e->getErrors());
            self::assertSame(['20000900746', '20000202018'], $e->getErrorCodes());
        }
    }

    public function testErrorsWithSuccessTrueStillThrow(): void
    {
        $this->transport->addJsonResponse(['success' => true, 'data' => [], 'errors' => ['Something is wrong']]);

        $this->expectException(ApiException::class);
        $this->client->call('AddressGeneral', 'getCities');
    }

    public function testInvalidJsonThrows(): void
    {
        $this->transport->addResponse('<html>502 Bad Gateway</html>');

        $this->expectException(InvalidResponseException::class);
        $this->client->call('AddressGeneral', 'getCities');
    }

    public function testMissingSuccessFieldThrows(): void
    {
        $this->transport->addResponse('{"data": []}');

        $this->expectException(InvalidResponseException::class);
        $this->client->call('AddressGeneral', 'getCities');
    }

    public function testTransportErrorIsNotRetriedByDefault(): void
    {
        $this->transport->addFailure()->addSuccess();

        try {
            $this->client->call('InternetDocument', 'save');
            self::fail('TransportException expected');
        } catch (TransportException) {
            self::assertSame(1, $this->transport->getRequestCount());
        }
    }

    public function testRetryableCallRetriesTwice(): void
    {
        $this->transport->addFailure()->addFailure()->addSuccess([['Ref' => 'x']]);

        $response = $this->client->call('AddressGeneral', 'getCities', [], true);

        self::assertSame(3, $this->transport->getRequestCount());
        self::assertSame('x', $response->data[0]['Ref']);
    }

    public function testRetryableCallGivesUpAfterTwoRetries(): void
    {
        $this->transport->addFailure()->addFailure()->addFailure()->addSuccess();

        try {
            $this->client->call('AddressGeneral', 'getCities', [], true);
            self::fail('TransportException expected');
        } catch (TransportException) {
            self::assertSame(3, $this->transport->getRequestCount());
        }
    }

    public function testApiErrorIsNotRetried(): void
    {
        $this->transport->addResponse(self::fixture('error'))->addSuccess();

        try {
            $this->client->call('AddressGeneral', 'getCities', [], true);
            self::fail('ApiException expected');
        } catch (ApiException) {
            self::assertSame(1, $this->transport->getRequestCount());
        }
    }

    public function testRateLimitedRetryableCallIsRetried(): void
    {
        $this->transport->addJsonResponse(self::rateLimited())->addSuccess([['Ref' => 'x']]);

        $response = $this->client->call('AddressGeneral', 'getWarehouses', [], true);

        self::assertSame(2, $this->transport->getRequestCount());
        self::assertSame('x', $response->data[0]['Ref']);
    }

    public function testRateLimitIsNotRetriedForNonRetryableCall(): void
    {
        $this->transport->addJsonResponse(self::rateLimited())->addSuccess();

        try {
            $this->client->call('InternetDocument', 'save');
            self::fail('ApiException expected');
        } catch (ApiException $e) {
            self::assertTrue($e->isRateLimited());
            self::assertSame(1, $this->transport->getRequestCount());
        }
    }

    public function testRateLimitGivesUpAfterRetries(): void
    {
        $this->transport->addJsonResponse(self::rateLimited())
            ->addJsonResponse(self::rateLimited())
            ->addJsonResponse(self::rateLimited())
            ->addSuccess();

        try {
            $this->client->call('AddressGeneral', 'getWarehouses', [], true);
            self::fail('ApiException expected');
        } catch (ApiException $e) {
            self::assertTrue($e->isRateLimited());
            self::assertSame(3, $this->transport->getRequestCount());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function rateLimited(): array
    {
        return [
            'success' => false,
            'data' => [],
            'errors' => ['To many requests'],
            'warnings' => [],
            'info' => [],
            'errorCodes' => [ApiException::RATE_LIMIT_ERROR_CODE],
        ];
    }

    public function testLogNeverContainsKeyOrProperties(): void
    {
        $this->transport->addFailure()->addResponse(self::fixture('error'));

        try {
            $this->client->call('InternetDocument', 'save', ['RecipientsPhone' => '380500000000'], true);
        } catch (ApiException) {
        }

        $log = $this->logger->dump();
        self::assertStringNotContainsString(self::API_KEY, $log);
        self::assertStringNotContainsString('380500000000', $log);
        self::assertStringContainsString('20000200068', $log);
        $error = $this->logger->byLevel('error')[0];
        self::assertSame('InternetDocument', $error['context']['model']);
        self::assertSame('save', $error['context']['method']);
        self::assertFalse($error['context']['success']);
        self::assertArrayHasKey('duration_ms', $error['context']);
    }

    public function testWarningsAreLoggedNotThrown(): void
    {
        $this->transport->addResponse(self::fixture('save'));
        $response = $this->client->call('InternetDocument', 'save');

        self::assertSame(['Recipient phone looks unusual'], $response->warnings);
        $warnings = $this->logger->byLevel('warning');
        self::assertCount(1, $warnings);
        self::assertSame(['Recipient phone looks unusual'], $warnings[0]['context']['warnings']);
        self::assertTrue($this->logger->byLevel('info')[0]['context']['success']);
    }
}

<?php

use PHPUnit\Framework\TestCase;

class WebhookLogTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::$values = [];
        Tools::$secure = true;
    }

    /**
     * @dataProvider retryableCodes
     */
    public function testIsRetryable($code, $expected)
    {
        $this->assertSame($expected, WebhookLog::isRetryable($code));
    }

    public function retryableCodes()
    {
        return [[0, true], [408, true], [429, true], [500, true], [503, true], [404, false], [400, false], [200, false], [302, false]];
    }

    public function testCustomRetryCodes()
    {
        Configuration::$values['PS_WEBHOOKS_RETRY_CODES'] = '0,404,4xx';

        $this->assertTrue(WebhookLog::isRetryable(404));
        $this->assertTrue(WebhookLog::isRetryable(418));
        $this->assertFalse(WebhookLog::isRetryable(500));
    }

    public function testNextRetryRules()
    {
        $this->assertEqualsWithDelta(time() + 60, strtotime(WebhookLog::getNextRetry(500, 1)), 3);
        $this->assertNull(WebhookLog::getNextRetry(404, 1));
        $this->assertNull(WebhookLog::getNextRetry(500, 4));
        $this->assertNotNull(WebhookLog::getNextRetry(500, 3));
        $this->assertNull(WebhookLog::getNextRetry(500, 1, 0));
        $this->assertNotNull(WebhookLog::getNextRetry(500, 5, 5));
    }

    public function testLastRetryDelayIsReused()
    {
        Configuration::$values['PS_WEBHOOKS_RETRY_DELAYS'] = '2,10';

        $this->assertEqualsWithDelta(time() + 600, strtotime(WebhookLog::getNextRetry(500, 5, 9)), 3);
    }

    public function testMaskHeaders()
    {
        $this->assertSame(
            "Authorization: ***\nHost: x\nX-Api-Key: ***",
            WebhookLog::maskHeaders(['Authorization: Bearer abc', 'Host: x', 'X-Api-Key: 1'])
        );
    }

    public function testSettingsFallBackToDefaults()
    {
        $this->assertSame(30, WebhookLog::getTimeout());
        $this->assertSame(65536, WebhookLog::getMaxBody());
        $this->assertSame(['passwd', 'secure_key', 'password'], WebhookLog::getExcludedFields());
        $this->assertSame(WebhookLog::DELIVERY_AFTER_RESPONSE, WebhookLog::getDeliveryMode());
        $this->assertTrue(WebhookLog::isEnabled());
    }

    public function testSslVerificationModes()
    {
        Tools::$secure = false;
        $this->assertFalse(WebhookLog::verifySsl());
        Configuration::$values['PS_WEBHOOKS_SSL_VERIFY'] = 1;
        $this->assertTrue(WebhookLog::verifySsl());
        Tools::$secure = true;
        Configuration::$values['PS_WEBHOOKS_SSL_VERIFY'] = 2;
        $this->assertFalse(WebhookLog::verifySsl());
    }

    /**
     * @dataProvider streaks
     */
    public function testFailureStreak(array $codes, $threshold, $expected)
    {
        $this->assertSame($expected, WebhookLog::isFailureStreak($codes, $threshold));
    }

    public function streaks()
    {
        return [
            'reaches threshold now' => [[500, 0, 502, 200], 3, true],
            'no previous deliveries' => [[500, 500, 500], 3, true],
            'streak already alerted' => [[500, 500, 500, 500], 3, false],
            'not enough failures' => [[500, 500], 3, false],
            'a success breaks it' => [[500, 200, 500], 3, false],
            'disabled' => [[500, 500, 500], 0, false],
        ];
    }

    public function testCronTokenIsStable()
    {
        $this->assertSame(WebhookLog::getCronToken(), WebhookLog::getCronToken());
        $this->assertSame(64, strlen(WebhookLog::getCronToken()));
    }
}

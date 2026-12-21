<?php

use App\Services\BillingService;
use App\Services\SupportWidget;
use PHPUnit\Framework\TestCase;

/** Support widget: the stored variant is always 11 or 12, and the menu only holds real targets. */
class SupportWidgetTest extends TestCase
{
    private string $original = '';

    protected function setUp(): void
    {
        $this->original = BillingService::setting(SupportWidget::KEY, '');
    }

    protected function tearDown(): void
    {
        BillingService::saveSetting(SupportWidget::KEY, $this->original === '' ? '11' : $this->original);
    }

    public function testStoredVariantIsReadBackAndSurvivesAReload(): void
    {
        SupportWidget::save('12');
        $this->assertSame(12, SupportWidget::variant());
        SupportWidget::save('11');
        $this->assertSame(11, SupportWidget::variant());
    }

    /** @dataProvider badValues */
    public function testOnlyElevenAndTwelveAreAccepted(string $value): void
    {
        SupportWidget::save('12');
        try {
            SupportWidget::save($value);
            $this->fail('accepted ' . var_export($value, true));
        } catch (\RuntimeException) {
        }
        $this->assertSame(12, SupportWidget::variant(), 'a rejected value must not change the stored one');
    }

    public static function badValues(): array
    {
        return [[''], ['0'], ['10'], ['13'], ['012'], ['11 '], ['11abc'], ['-12'], ['1e1']];
    }

    public function testCorruptStoredValueFallsBackToEleven(): void
    {
        BillingService::saveSetting(SupportWidget::KEY, '99');
        $this->assertSame(11, SupportWidget::variant());
    }

    public function testMenuKeepsTheSupportBotAndOnlyConfiguredChannels(): void
    {
        $ids = static fn(array $items): array => array_column($items, 'id');
        $withBot = SupportWidget::items('ru', 'https://t.me/SavfinSupportBot', [], '');
        $this->assertSame(['telegram', 'faq', 'lessons'], $ids($withBot));
        $this->assertSame('https://t.me/SavfinSupportBot', $withBot[0]['href']);

        $noBot = SupportWidget::items('tj', '', [], '');
        $this->assertSame(['contacts', 'faq', 'lessons'], $ids($noBot), 'without a bot the old button led to /contacts');

        $all = SupportWidget::items('ru', 'https://t.me/SavfinSupportBot', ['CONTACT_WHATSAPP' => '+992 900 00 00 01', 'CONTACT_PHONE' => '+992 900 00 00 02'], '');
        $this->assertSame(['telegram', 'whatsapp', 'phone', 'faq', 'lessons'], $ids($all));
        foreach ($all as $it) {
            $this->assertMatchesRegularExpression('#^(https://|tel:\+|/)#', $it['href']);
        }
    }
}

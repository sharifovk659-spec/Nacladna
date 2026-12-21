<?php

namespace Tests;

use App\Controllers\SiteController;
use App\Core\Database;
use App\Services\SupportBot;
use App\Services\SupportService;
use App\Services\SupportTelegram;
use PHPUnit\Framework\TestCase;

/** Support center: tenant scope, unread, statuses, duplicate protection and attachment rules. Scratch DB only; no Telegram. */
class SupportCenterTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        if (!preg_match('/scratch|test/', (string)Database::getInstance()->query('SELECT DATABASE()')->fetchColumn())) { self::fail('REFUSING'); }
        unset($_ENV['SUPPORT_BOT_TOKEN']);
    }

    private function telegramTicket(?int $userId = null): int
    {
        return SupportService::createExternal(['source' => 'telegram', 'subject' => 'Тест', 'user_id' => $userId, 'tg_user_id' => random_int(1, 1000000000), 'tg_chat_id' => 5, 'contact_name' => 'T']);
    }

    public function testBotTicketIsVisibleOnlyToItsOwnVerifiedUser(): void
    {
        $id = $this->telegramTicket(1);
        $this->assertNotNull(SupportService::find($id, 999999, 1));
        $this->assertNull(SupportService::find($id, 999999, 2));
        $this->assertNull(SupportService::find($id, 999999));
        $this->assertNull(SupportService::find($this->telegramTicket(), 999999, 1), 'unverified author stays console-only');
    }

    public function testUnreadStatusesAndReopening(): void
    {
        $id = $this->telegramTicket();
        SupportService::addMessage($id, 'tenant', 'T', 'один');
        SupportService::addMessage($id, 'tenant', 'T', 'два');
        $unread = static fn() => (int)SupportService::list(null, SupportService::number($id))[0]['unread'];
        $this->assertSame(2, $unread());
        SupportService::markRead($id);
        $this->assertSame(0, $unread());
        SupportService::setStatus($id, 'resolved');
        SupportService::addMessage($id, 'tenant', 'T', 'снова');
        $this->assertSame('in_progress', SupportService::find($id)['status']);
        SupportService::setStatus($id, 'closed');
        $this->assertSame('closed', SupportService::find($id)['status']);
        $this->expectException(\RuntimeException::class);
        SupportService::setStatus($id, 'deleted');
    }

    public function testRepeatedReplyFormStoresOneMessage(): void
    {
        $id = SupportService::createExternal(['source' => 'site', 'subject' => 'Сайт']);
        $key = bin2hex(random_bytes(16));
        SupportService::reply($id, 'admin', 'op', 'Ответ оператора', null, $key);
        SupportService::reply($id, 'admin', 'op', 'Ответ оператора', null, $key);
        $t = SupportService::find($id);
        $this->assertCount(1, $t['messages']);
        $this->assertSame('none', $t['messages'][0]['delivery'], 'a website request has no chat to deliver to');
        $this->assertSame('answered', $t['status']);
    }

    public function testDuplicateUpdateIsIgnored(): void
    {
        $update = ['update_id' => random_int(1, PHP_INT_MAX >> 8), 'message' => ['chat' => ['id' => -5, 'type' => 'group'], 'from' => ['id' => 5]]];
        $this->assertTrue(SupportBot::handle($update));
        $this->assertFalse(SupportBot::handle($update));
    }

    public function testDangerousAttachmentsAreRefused(): void
    {
        foreach ([['<?php echo 1;', 'a.php'], ['<?php echo 1;', 'a.jpg'], ['<html><script></script></html>', 'a.txt'], ['MZ', 'a.exe'], ['', 'a.pdf'], [str_repeat('a', 20), 'a.txt']] as $i => [$bytes, $name]) {
            try {
                SupportTelegram::store($bytes, $name, $i === 5 ? 10 : SupportTelegram::MAX_FILE);
                $this->fail("accepted {$name}");
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $ok = SupportTelegram::store("%PDF-1.4\n", '../../evil name.pdf');
        $this->assertMatchesRegularExpression('~^\d{6}/[a-f0-9]{32}\.bin$~', $ok['file_path']);
        $this->assertStringNotContainsString('..', $ok['file_name']);
        unlink(SupportTelegram::dir() . '/' . $ok['file_path']);
    }

    public function testContactsUseTheSupportBotOnlyWhenConfigured(): void
    {
        $this->assertSame([], SiteController::contactChannels([]));
        $c = SiteController::contactChannels(['SUPPORT_BOT_USERNAME' => 'SavfinSupportBot', 'CONTACT_TELEGRAM' => '@other_channel']);
        $this->assertSame('https://t.me/SavfinSupportBot', $c[0]['href']);
    }
}

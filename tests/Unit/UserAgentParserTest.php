<?php

namespace Tests\Unit;

use App\Support\UserAgentParser;
use PHPUnit\Framework\TestCase;

class UserAgentParserTest extends TestCase
{
    public function test_it_parses_desktop_chrome_on_windows(): void
    {
        $parsed = UserAgentParser::parse(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
        );

        $this->assertSame('Chrome', $parsed['browser']);
        $this->assertSame('Windows', $parsed['os']);
        $this->assertSame('Desktop', $parsed['device']);
        $this->assertFalse(UserAgentParser::isBot(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
        ));
    }

    public function test_it_parses_mobile_safari_on_ios(): void
    {
        $ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

        $parsed = UserAgentParser::parse($ua);

        $this->assertSame('Safari', $parsed['browser']);
        $this->assertSame('iOS', $parsed['os']);
        $this->assertSame('Mobile', $parsed['device']);
    }

    public function test_it_parses_edge_before_chrome(): void
    {
        $parsed = UserAgentParser::parse(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0'
        );

        $this->assertSame('Edge', $parsed['browser']);
    }

    public function test_it_does_not_treat_a_cubot_phone_as_a_bot(): void
    {
        $ua = 'Mozilla/5.0 (Linux; Android 10; CUBOT KINGKONG) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/88.0.4324.181 Mobile Safari/537.36';

        $this->assertFalse(UserAgentParser::isBot($ua));

        $parsed = UserAgentParser::parse($ua);

        $this->assertSame('Chrome', $parsed['browser']);
        $this->assertSame('Android', $parsed['os']);
        $this->assertSame('Mobile', $parsed['device']);
    }

    public function test_it_flags_crawlers_and_empty_user_agents(): void
    {
        $this->assertTrue(UserAgentParser::isBot(null));
        $this->assertTrue(UserAgentParser::isBot('   '));
        $this->assertTrue(UserAgentParser::isBot(
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
        ));
        $this->assertTrue(UserAgentParser::isBot('curl/8.0.0'));
        $this->assertTrue(UserAgentParser::isBot('Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'));
    }
}

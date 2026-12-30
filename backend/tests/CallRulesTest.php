<?php

declare(strict_types=1);

use eSpace\App\Support\CallRules;
use eSpace\App\Support\RingFlag;
use PHPUnit\Framework\TestCase;

/** Voice calls: the school's hours, what a call leaves in the chat, and voice only */
final class CallRulesTest extends TestCase
{
    public function testHours(): void
    {
        $this->assertTrue(CallRules::withinHours('07:00', '20:00', '07:00'));
        $this->assertTrue(CallRules::withinHours('07:00', '20:00', '19:59'));
        $this->assertFalse(CallRules::withinHours('07:00', '20:00', '20:00'));
        $this->assertFalse(CallRules::withinHours('07:00', '20:00', '06:59'));
        $this->assertSame('07:05', CallRules::hour('7:05:00'));
        $this->assertNull(CallRules::hour('24:00'));
        $this->assertNull(CallRules::hour(['07:00']));
        $this->assertSame('8:00 pm', CallRules::spoken('20:00'));
    }

    public function testSummary(): void
    {
        $this->assertSame('Voice call, 4 min', CallRules::summary('answered', 250));
        $this->assertSame('Voice call, 1 sec', CallRules::summary('answered', 0));
        $this->assertSame('Missed voice call', CallRules::summary('missed', 0));
        $this->assertSame('Missed voice call', CallRules::summary('cancelled', 0));
    }

    public function testOnlyVoiceIsPassedOn(): void
    {
        $sdp = fn (string $media, string $type = 'offer') => json_encode(['type' => $type, 'sdp' => "v=0\r\ns=-\r\n$media"]);
        $this->assertTrue(CallRules::validSignal('offer', $sdp("m=audio 9 UDP/TLS/RTP/SAVPF 111\r\n")));
        $this->assertFalse(CallRules::validSignal('offer', $sdp("m=audio 9 X 111\r\nm=video 9 X 96\r\n")));
        $this->assertFalse(CallRules::validSignal('offer', $sdp("m=application 9 X webrtc-datachannel\r\n")));
        $this->assertFalse(CallRules::validSignal('answer', $sdp("m=audio 9 X 111\r\n")));
        $this->assertTrue(CallRules::validSignal('ice', '{"candidate":"candidate:1 1 udp 1 10.0.0.1 5 typ host"}'));
        $this->assertFalse(CallRules::validSignal('ice', str_repeat('x', 3000)));
        $this->assertFalse(CallRules::validSignal('chat', '{"candidate":""}'));
        $this->assertFalse(CallRules::validSignal('offer', 'not json'));
    }

    public function testRelaySignInsRunOut(): void
    {
        $this->assertSame([], CallRules::iceServers('', 'turn:x', '', 'me', 1000));
        [$stun, $turn] = CallRules::iceServers('stun:x', 'turn:x, turns:x', 'key', 'me', 1000);
        $this->assertSame(['stun:x'], $stun['urls']);
        $this->assertSame(['turn:x', 'turns:x'], $turn['urls']);
        $this->assertSame('15400:me', $turn['username']);
        $this->assertSame(base64_encode(hash_hmac('sha1', '15400:me', 'key', true)), $turn['credential']);
    }

    public function testRingFlag(): void
    {
        $key = sha1('test' . random_int(1, PHP_INT_MAX));
        $this->assertFalse(RingFlag::isRinging($key));
        RingFlag::set($key);
        $this->assertTrue(RingFlag::isRinging($key));
        RingFlag::clear($key);
        $this->assertFalse(RingFlag::isRinging($key));
        $this->assertFalse(RingFlag::isRinging('../../.env'));
    }
}

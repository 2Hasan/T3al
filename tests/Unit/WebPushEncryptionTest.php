<?php

namespace Tests\Unit;

use App\Support\WebPush;
use PHPUnit\Framework\TestCase;

class WebPushEncryptionTest extends TestCase
{
    /**
     * The worked example in RFC 8291, appendix A. A browser can only read our messages if
     * the bytes match it exactly.
     */
    public function test_encryption_matches_the_example_in_the_standard(): void
    {
        $senderPublic = WebPush::decode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $senderPrivate = WebPush::decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw');
        $privateKeyFile = "-----BEGIN EC PRIVATE KEY-----\n"
            .chunk_split(base64_encode(hex2bin('30770201010420').$senderPrivate.hex2bin('a00a06082a8648ce3d030107a144034200').$senderPublic), 64, "\n")
            .'-----END EC PRIVATE KEY-----';

        $message = WebPush::encrypt(
            'When I grow up, I want to be a watermelon',
            WebPush::decode('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            WebPush::decode('BTBZMqHH6r4Tts7J_aSIgg'),
            $privateKeyFile,
            WebPush::decode('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            WebPush::encode($message),
        );
    }

    public function test_only_known_browser_push_services_are_accepted(): void
    {
        $this->assertTrue(WebPush::isAllowedEndpoint('https://fcm.googleapis.com/fcm/send/abc'));
        $this->assertTrue(WebPush::isAllowedEndpoint('https://web.push.apple.com/abc'));
        $this->assertTrue(WebPush::isAllowedEndpoint('https://updates.push.services.mozilla.com/wpush/v2/abc'));
        $this->assertTrue(WebPush::isAllowedEndpoint('https://wns2-par02p.notify.windows.com/w/?token=abc'));

        $this->assertFalse(WebPush::isAllowedEndpoint('http://fcm.googleapis.com/fcm/send/abc'));
        $this->assertFalse(WebPush::isAllowedEndpoint('https://127.0.0.1/admin'));
        $this->assertFalse(WebPush::isAllowedEndpoint('https://evilpush.apple.com.example.com/abc'));
        $this->assertFalse(WebPush::isAllowedEndpoint('https://notpush.apple.com.evil.test'));
        $this->assertFalse(WebPush::isAllowedEndpoint('https://fcm.googleapis.com:8080/abc'));
        $this->assertFalse(WebPush::isAllowedEndpoint('https://user@fcm.googleapis.com/abc'));
        $this->assertFalse(WebPush::isAllowedEndpoint('not a url'));
    }
}

<?php

namespace Risistar\Tests\Unit;

use BBCode;

/**
 * BBCode output must never carry author HTML, script URLs, images from
 * unknown hosts or tag soup that a browser would rewrite.
 */
class BBCodeSecurityTest extends UnitTestCase
{
    private const ALLOWED_TAGS = ['strong', 'em', 'u', 'del', 's', 'q', 'h1', 'h2', 'h3', 'div', 'blockquote',
        'ul', 'ol', 'li', 'span', 'a', 'img', 'code', 'br'];

    private const ALLOWED_ATTRIBUTES = ['class', 'style', 'href', 'target', 'rel', 'src', 'alt', 'loading', 'referrerpolicy'];

    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath() . 'includes/classes/BBCode.class.php';
    }

    public function testAllianceMedia(): void
    {
        $video = 'https://i.imgur.com/LZCAHrE.mp4';
        $this->assertSame('', BBCode::sanitizeImageUrl($video));
        $this->assertStringContainsString('<video ', BBCode::parse("[img]{$video}[/img]", false));
        $this->assertStringNotContainsString('<video ', BBCode::parse("[img]{$video}[/img]"));
        $this->assertStringNotContainsString('<video ', BBCode::parse('[img]https://i.imgur.com.example.org/a.mp4[/img]', false));
        foreach ([256, 512] as $size) {
            $url = "https://cloud-v2.onche.org/f/0b1lqp4m8tjk2piztayq078zyh/$size.webp";
            $this->assertSame($url, BBCode::sanitizeImageUrl($url));
        }
    }

    public static function xssVectors(): array
    {
        return [
            'script tag' => ['<script>alert(1)</script>'],
            'svg onload' => ['<svg onload=alert(1)>'],
            'img onerror' => ['<img src=x onerror=alert(1)>'],
            'escaped script' => ['&lt;script&gt;alert(1)&lt;/script&gt;'],
            'javascript link' => ['[url=javascript:alert(1)]x[/url]'],
            'javascript link, mixed case' => ['[url=JaVaScRiPt:alert(1)]x[/url]'],
            'javascript plain link' => ['[url]javascript:alert(1)[/url]'],
            'data link' => ['[url=data:text/html;base64,PHNjcmlwdD4=]x[/url]'],
            'attribute break in link label' => ['[url=https://x.com]a" onmouseover="alert(1)[/url]'],
            'attribute break in link href' => ['[url=https://x.com/" onmouseover="alert(1)]a[/url]'],
            'attribute break in image alt' => ['[img=https://i.imgur.com/a.png]x" onerror="alert(1)[/img]'],
            'javascript image' => ['[img]javascript:alert(1)[/img]'],
            'data image' => ['[img]data:image/svg+xml,<svg onload=alert(1)>[/img]'],
            'mismatched heading' => ['[h1]x[/h6]'],
            'css injection in colour' => ['[color=red;background:url(javascript:1)]x[/color]'],
            'expression in colour' => ['[color=expression(alert(1))]x[/color]'],
            'huge size' => ['[size=9999]x[/size]'],
            'email with markup' => ['[email]a@b.co"><script>alert(1)</script>[/email]'],
            'misnested tags' => ['[b][i]x[/b][/i]'],
            'heading in heading' => ['[h2][h1]x[/h1][/h2]'],
            'link in link' => ['[url=https://a.com][url=https://b.com]x[/url][/url]'],
            'item in item' => ['[ul][li]a[li]b[/li][/li][/ul]'],
            'quote escaped by the form' => [htmlspecialchars('<b onclick="x">it\'s</b>', ENT_QUOTES, 'UTF-8')],
            'code with markup' => ['[code]<script>alert(1)</script>[/code]'],
            'deep nesting' => [str_repeat('[b]', 200) . 'x' . str_repeat('[/b]', 200)],
        ];
    }

    /**
     * @dataProvider xssVectors
     */
    public function testOutputOnlyHoldsAllowedMarkup(string $input): void
    {
        $html = BBCode::parse($input);

        $this->assertSafeMarkup($html);
        $this->assertWellNested($html);
    }

    public function testAuthorHtmlIsShownAsText(): void
    {
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', BBCode::parse('<script>alert(1)</script>'));
    }

    public function testTextEscapedByTheFormIsNotEscapedTwice(): void
    {
        $raw = 'Il dit "l\'été <b>"';
        $quoted = htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');

        $this->assertSame(BBCode::parse($raw), BBCode::parse($quoted));
        $this->assertSame($raw, $this->visibleText(BBCode::parse($quoted)));
    }

    public function testRefusedLinksStayPlainText(): void
    {
        foreach (['[url=javascript:alert(1)]x[/url]', '[url]javascript:alert(1)[/url]', '[url=vbscript:x]x[/url]',
            '[url=file:///etc/passwd]x[/url]', '[url=//evil.com]x[/url]', '[url=https://user:pw@evil.com]x[/url]'] as $input) {
            $this->assertStringNotContainsString('<a', BBCode::parse($input), $input);
        }
    }

    public function testLinkLabelCannotAddAttributes(): void
    {
        $attributes = $this->attributesOf(BBCode::parse('[url=https://x.com]a" onmouseover="alert(1)[/url]'), 'a');

        $this->assertSame(['href' => 'https://x.com', 'target' => '_blank', 'rel' => 'noopener noreferrer'], $attributes[0]);
    }

    public function testImageAltCannotAddAttributes(): void
    {
        $attributes = $this->attributesOf(BBCode::parse('[img=https://i.imgur.com/a.png]x" onerror="alert(1)[/img]'), 'img');

        $this->assertCount(1, $attributes);
        $this->assertSame('x" onerror="alert(1)', $attributes[0]['alt']);
        $this->assertArrayNotHasKey('onerror', $attributes[0]);
    }

    public function testColourOnlyTakesHexOrKnownNames(): void
    {
        $this->assertStringNotContainsString('style', BBCode::parse('[color=red;background:url(javascript:1)]x[/color]'));
        $this->assertStringNotContainsString('style', BBCode::parse('[color=#ff88001]x[/color]'));
    }

    public function testSizeIsKeptBetweenTheLimits(): void
    {
        $this->assertStringNotContainsString('style', BBCode::parse('[size=16;color:red]x[/size]'));
    }

    public static function refusedImages(): array
    {
        return [
            'game action (CSRF)' => ['https://test.onchbot.fr/game.php?page=alliance&mode=close'],
            'unknown host (IP grabber)' => ['https://evil.com/track.png'],
            'plain http' => ['http://i.imgur.com/a.png'],
            'svg' => ['https://i.imgur.com/a.svg'],
            'php' => ['https://i.imgur.com/a.php'],
            'png in the query only' => ['https://i.imgur.com/a.php?x=.png'],
            'look-alike host' => ['https://i.imgur.com.evil.com/a.png'],
            'host in the path' => ['https://evil.com/i.imgur.com/a.png'],
            'other subdomain' => ['https://evil.i.imgur.com/a.png'],
            'custom port' => ['https://i.imgur.com:8443/a.png'],
            'credentials' => ['https://user@i.imgur.com/a.png'],
            'dot segments' => ['https://i.imgur.com/../a.png'],
            'encoded dot segments' => ['https://i.imgur.com/%2e%2e/a.png'],
            'IP address' => ['https://127.0.0.1/a.png'],
            'javascript' => ['javascript:alert(1)//a.png'],
            'data' => ['data:image/png;base64,iVBORw0KGgo='],
            'space' => ['https://i.imgur.com/a b.png'],
            'protocol-relative' => ['//i.imgur.com/a.png'],
        ];
    }

    /**
     * @dataProvider refusedImages
     */
    public function testImageIsRefused(string $url): void
    {
        $this->assertSame('', BBCode::sanitizeImageUrl($url));

        $html = BBCode::parse('[img]' . $url . '[/img]');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertSafeMarkup($html);
    }

    public static function allowedImages(): array
    {
        return [
            ['https://image.noelshack.com/fichiers/2026/10/a.png'],
            ['https://i.imgur.com/abc123.webp'],
            ['https://i.ibb.co/xyz/banner.jpg'],
            ['https://www.zupimages.net/up/26/10/logo.jpeg'],
            ['https://files.catbox.moe/abc.gif'],
            ['https://i.postimg.cc/abc/logo.PNG'],
            ['https://i.redd.it/abc.jpg'],
        ];
    }

    /**
     * @dataProvider allowedImages
     */
    public function testImageFromAnAllowedHostIsShown(string $url): void
    {
        $this->assertSame($url, BBCode::sanitizeImageUrl($url));

        $attributes = $this->attributesOf(BBCode::parse('[img]' . $url . '[/img]'), 'img');
        $this->assertCount(1, $attributes);
        $this->assertSame($url, $attributes[0]['src']);
        $this->assertSame('no-referrer', $attributes[0]['referrerpolicy']);
    }

    public function testImageAddressEscapedByTheFormIsAccepted(): void
    {
        $this->assertSame('https://i.imgur.com/a.png?a=1&b=2', BBCode::sanitizeImageUrl('https://i.imgur.com/a.png?a=1&amp;b=2'));
    }

    public function testLinkSanitizer(): void
    {
        $this->assertSame('https://risistar.fr/forum?a=1&b=2', BBCode::sanitizeLinkUrl(' https://risistar.fr/forum?a=1&amp;b=2 '));
        $this->assertSame('http://example.org', BBCode::sanitizeLinkUrl('http://example.org'));
        foreach (['javascript:alert(1)', 'JAVASCRIPT:alert(1)', 'data:text/html,x', 'vbscript:x', 'file:///etc/passwd',
            '//evil.com', 'https://', 'https://user:pw@evil.com', 'https://evil.com/a b', "https://evil.com/\x01",
            'https://evil.com/"onmouseover=x', 'ftp://evil.com', 'https://localhost', ''] as $url) {
            $this->assertSame('', BBCode::sanitizeLinkUrl($url), $url);
        }
    }

    private function assertSafeMarkup(string $html): void
    {
        foreach ($this->elements($html) as $element) {
            $tag = strtolower($element->localName);
            $this->assertContains($tag, self::ALLOWED_TAGS, $html);

            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->name);
                $value = $attribute->value;
                $this->assertContains($name, self::ALLOWED_ATTRIBUTES, $html);

                if ($name === 'href') {
                    $this->assertMatchesRegularExpression('~^(https?://|mailto:)~', $value, $html);
                    if (strpos($value, 'mailto:') !== 0) {
                        $this->assertSame($value, BBCode::sanitizeLinkUrl($value), $html);
                    }
                }

                if ($name === 'src') {
                    $this->assertSame($value, BBCode::sanitizeImageUrl($value), $html);
                }

                if ($name === 'style') {
                    $this->assertMatchesRegularExpression('~^(text-align:center|font-size:(1\d|2[0-8])px|color:(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]+))$~', $value, $html);
                }
            }
        }
    }

    /** The browser keeps the exact tree we wrote: no tag reopened, closed early or moved. */
    private function assertWellNested(string $html): void
    {
        preg_match_all('~<(/?)([a-z0-9]+)[^>]*>~', $html, $matches, PREG_SET_ORDER);
        $written = [];
        foreach ($matches as $match) {
            if (in_array($match[2], ['br', 'img'], true)) {
                $written[] = '<' . $match[2] . '>';
                continue;
            }
            $written[] = '<' . $match[1] . $match[2] . '>';
        }

        $this->assertSame($written, $this->parsedEvents($this->root($html)), $html);
    }

    private function parsedEvents($node): array
    {
        $events = [];
        foreach ($node->childNodes as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $tag = strtolower($child->localName);
            $events[] = '<' . $tag . '>';
            if (in_array($tag, ['br', 'img'], true)) {
                continue;
            }
            $events = array_merge($events, $this->parsedEvents($child));
            $events[] = '</' . $tag . '>';
        }

        return $events;
    }

    private function root(string $html)
    {
        $document = \Dom\HTMLDocument::createFromString(
            '<!DOCTYPE html><html><head><title>t</title></head><body><div id="bb-root">' . $html . '</div></body></html>',
            LIBXML_NOERROR
        );

        return $document->getElementById('bb-root');
    }

    private function elements(string $html): array
    {
        return iterator_to_array($this->root($html)->getElementsByTagName('*'), false);
    }

    private function attributesOf(string $html, string $tag): array
    {
        $list = [];
        foreach ($this->elements($html) as $element) {
            if (strtolower($element->localName) !== $tag) {
                continue;
            }
            $attributes = [];
            foreach ($element->attributes as $attribute) {
                $attributes[$attribute->name] = $attribute->value;
            }
            $list[] = $attributes;
        }

        return $list;
    }

    private function visibleText(string $html): string
    {
        return $this->root($html)->textContent;
    }

    public function testLinksAndEmailsStayPlainTextWhenLinksAreDisabled(): void
    {
        $out = \BBCode::parse('[b]Hello[/b] [url=https://example.com]click[/url] [url]https://example.com[/url] [email]a@example.com[/email]', false);
        $this->assertStringNotContainsString('<a ', $out);
        $this->assertStringContainsString('[url=https://example.com]click[/url]', $out);
        $this->assertStringContainsString('[email]a@example.com[/email]', $out);
    }
}

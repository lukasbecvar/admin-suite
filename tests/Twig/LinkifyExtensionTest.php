<?php

namespace App\Tests\Twig;

use Twig\Environment;
use Twig\Loader\ArrayLoader;
use App\Twig\LinkifyExtension;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class LinkifyExtensionTest
 *
 * Test cases for linkify twig extension
 *
 * @package App\Tests\Twig
 */
#[CoversClass(LinkifyExtension::class)]
class LinkifyExtensionTest extends TestCase
{
    private LinkifyExtension $linkifyExtension;

    protected function setUp(): void
    {
        $this->linkifyExtension = new LinkifyExtension();
    }

    /**
     * Link data provider
     *
     * @return array<int,array<int,string>> The link data
     */
    public static function provideLinkifyTextData(): array
    {
        return [
            [
                'Check this out: http://example.com',
                'Check this out: <a href="http://example.com" class="link" target="_blank">http://example.com</a>'
            ],
            [
                'Visit https://example.com for more info.',
                'Visit <a href="https://example.com" class="link" target="_blank">https://example.com</a> for more info.'
            ],
            [
                'No links here!',
                'No links here!'
            ],
            [
                'Multiple links: http://example.com and https://example.org',
                'Multiple links: <a href="http://example.com" class="link" target="_blank">http://example.com</a> and <a href="https://example.org" class="link" target="_blank">https://example.org</a>'
            ],
            [
                '',
                ''
            ],
            [
                'http://',
                'http://'
            ]
        ];
    }

    /**
     * Test get filters
     *
     * @return void
     */
    public function testGetFilters(): void
    {
        // call tested method
        $filters = $this->linkifyExtension->getFilters();

        // assert result
        $this->assertCount(1, $filters);
        $this->assertEquals('linkify', $filters[0]->getName());
        $this->assertEquals([$this->linkifyExtension, 'linkifyText'], $filters[0]->getCallable());
    }

    /**
     * Test linkify text
     *
     * @return void
     */
    #[DataProvider('provideLinkifyTextData')]
    public function testLinkifyText(string $input, string $expected): void
    {
        // call tested method
        $result = $this->linkifyExtension->linkifyText($input);

        // assert result
        $this->assertEquals($expected, $result);
    }

    /**
     * Test linkify filter escapes html in twig template
     *
     * @return void
     */
    public function testLinkifyFilterEscapesHtmlInTemplate(): void
    {
        $twig = new Environment(new ArrayLoader([
            'plain' => '{{ text|linkify }}',
            'escaped' => '{{ text|e|linkify }}'
        ]), ['autoescape' => 'html']);
        $twig->addExtension($this->linkifyExtension);

        // assert html is escaped
        $payload = '<img src=x onerror=alert(1)>';
        $this->assertSame('&lt;img src=x onerror=alert(1)&gt;', $twig->render('plain', ['text' => $payload]));

        // assert already escaped input is not escaped twice
        $this->assertSame('&lt;img src=x onerror=alert(1)&gt;', $twig->render('escaped', ['text' => $payload]));

        // assert link cannot break out of href attribute
        $this->assertStringNotContainsString('" onmouseover', $twig->render('plain', ['text' => 'http://a.b/" onmouseover=alert(1)']));
        $this->assertStringContainsString('<a href="http://a.b"', $twig->render('plain', ['text' => 'http://a.b']));
    }
}

<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Tests\Unit\ViewHelpers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

final class HeadlineViewHelperTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    protected function tearDown(): void
    {
        unset($GLOBALS['USER']['z7_semantilizer'], $GLOBALS['TYPO3_REQUEST'], $GLOBALS['BE_USER']);
        parent::tearDown();
    }

    private function render(string $template, array $variables = []): string
    {
        $view = new TemplateView();
        $view->getRenderingContext()->getViewHelperResolver()->addNamespace('s', 'Zeroseven\\Semantilizer\\ViewHelpers');
        $view->getRenderingContext()->getTemplatePaths()->setTemplateSource($template);
        $view->assignMultiple($variables);

        return trim((string)$view->render());
    }

    public static function headlineTypeDataProvider(): array
    {
        return [
            'h1' => [1, '<h1>Text</h1>'],
            'h6' => [6, '<h6>Text</h6>'],
            'no type falls back to div' => [0, '<div data-heading="true">Text</div>'],
            'invalid type falls back to div' => [9, '<div data-heading="true">Text</div>'],
        ];
    }

    #[Test]
    #[DataProvider('headlineTypeDataProvider')]
    public function rendersTagForHeadlineType(int $type, string $expected): void
    {
        self::assertSame($expected, $this->render('<s:headline type="{type}">Text</s:headline>', ['type' => $type]));
    }

    #[Test]
    public function contentArgumentIsEscaped(): void
    {
        self::assertSame(
            '<h2>&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;more&quot;</h2>',
            $this->render('<s:headline type="2" content="{value}" />', ['value' => '<script>alert(1)</script> & "more"'])
        );
    }

    #[Test]
    public function childContentIsEscapedByFluidAndKeepsMarkup(): void
    {
        self::assertSame(
            '<h2><a href="#">&lt;script&gt;alert(1)&lt;/script&gt;</a></h2>',
            $this->render('<s:headline type="2"><a href="#">{value}</a></s:headline>', ['value' => '<script>alert(1)</script>'])
        );
    }

    #[Test]
    public function emptyContentRendersNothing(): void
    {
        self::assertSame('', $this->render('<s:headline type="2" content="" />'));
        self::assertSame('', $this->render('<s:headline type="2">  </s:headline>'));
    }

    #[Test]
    public function arbitraryTagAttributesArePassedThrough(): void
    {
        self::assertSame(
            '<h3 class="a" id="b" title="c" data-foo="d">Text</h3>',
            $this->render('<s:headline type="3" class="a" id="b" title="c" data-foo="d">Text</s:headline>')
        );
    }

    #[Test]
    public function childAndSiblingHeadlinesFollowTheirRelation(): void
    {
        $output = $this->render(
            '<s:headline type="2" relationId="parent">Parent</s:headline>'
            . '<s:headline.child of="parent">Child</s:headline.child>'
            . '<s:headline.sibling of="parent">Sibling</s:headline.sibling>'
        );

        self::assertSame('<h2>Parent</h2><h3>Child</h3><h2>Sibling</h2>', $output);
    }

    #[Test]
    public function relationsOfReusedViewHelpersDoNotLeak(): void
    {
        $output = $this->render(
            '<f:for each="{0: 1, 1: 4}" as="type"><s:headline type="{type}" relationId="loop{type}">H{type}</s:headline></f:for>'
            . '<s:headline.child of="loop1">Child of H1</s:headline.child>'
        );

        self::assertSame('<h1>H1</h1><h4>H4</h4><h2>Child of H1</h2>', $output);
    }

    #[Test]
    public function noEditInformationWithoutSemantilizerRequest(): void
    {
        $output = $this->render('<s:headline type="2" edit="tt_content:1:header_type">Text</s:headline>');

        self::assertStringNotContainsString('data-semantilizer', $output);
    }

    private function simulateSemantilizerRequest(string $headerValue): void
    {
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->method('check')->willReturn(true);
        $GLOBALS['BE_USER'] = $backendUser;
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/', 'GET', null, ['X-Semantilizer' => $headerValue]);
    }

    private function getSemantilizerData(string $output): ?array
    {
        if (!preg_match('/data-semantilizer="([^"]*)"/', $output, $matches)) {
            return null;
        }

        return json_decode(htmlspecialchars_decode($matches[1]), true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function editSetupIsBoundToTheTokenOfTheSemantilizerRequest(): void
    {
        $token = str_repeat('0123456789abcdef', 2);
        $this->simulateSemantilizerRequest($token);

        $data = $this->getSemantilizerData($this->render('<s:headline type="2" edit="tx_test:5:header_type">Text</s:headline>'));

        self::assertSame('tx_test', $data['table'] ?? null);
        self::assertSame(5, $data['uid'] ?? null);
        self::assertSame('header_type', $data['field'] ?? null);
        self::assertSame($token, $data['token'] ?? null);
    }

    public static function invalidTokenDataProvider(): array
    {
        return [
            'legacy header value' => ['true'],
            'too short' => ['0123456789abcdef'],
            'invalid characters' => [str_repeat('0123456789abcdeX', 2)],
            'injected markup' => [str_repeat('0123456789abcdef', 2) . '"><b>'],
        ];
    }

    #[Test]
    #[DataProvider('invalidTokenDataProvider')]
    public function noEditSetupWithoutValidToken(string $headerValue): void
    {
        $this->simulateSemantilizerRequest($headerValue);

        $data = $this->getSemantilizerData($this->render('<s:headline type="2" relationId="r1" edit="tx_test:5:header_type">Text</s:headline>'));

        self::assertSame(['relationId' => 'r1'], $data);
    }
}

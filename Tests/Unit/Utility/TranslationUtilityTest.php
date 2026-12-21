<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Tests\Unit\Utility;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Zeroseven\Semantilizer\Utility\TranslationUtility;

final class TranslationUtilityTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!method_exists(LocalizationRepository::class, 'getRecordTranslation')) {
            self::markTestSkipped('LocalizationRepository::getRecordTranslation() is only available in TYPO3 >= 14.');
        }
    }

    private function getTranslatedRecord(?RawRecord $translation): ?array
    {
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->workspace = 3;

        // The workspace has to be passed, the repository uses the live workspace by default
        $repository = $this->createMock(LocalizationRepository::class);
        $repository->expects(self::once())->method('getRecordTranslation')->with('tt_content', 5, 1, 3)->willReturn($translation);
        GeneralUtility::addInstance(LocalizationRepository::class, $repository);

        return TranslationUtility::getTranslatedRecord('tt_content', 5, 1, $backendUser);
    }

    #[Test]
    public function translationIsReadFromTheWorkspaceOfTheBackendUser(): void
    {
        $translation = $this->createMock(RawRecord::class);
        $translation->method('toArray')->willReturn(['uid' => 6]);

        self::assertSame(['uid' => 6], $this->getTranslatedRecord($translation));
    }

    #[Test]
    public function missingTranslationReturnsNull(): void
    {
        self::assertNull($this->getTranslatedRecord(null));
    }
}

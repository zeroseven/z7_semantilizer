<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Utility;

use TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class TranslationUtility
{
    /**
     * Returns the translation of a record in the workspace of the backend user.
     */
    public static function getTranslatedRecord(string $table, int $uid, int $languageUid, BackendUserAuthentication $backendUser): ?array
    {
        // TYPO3 >= 14
        if (method_exists(LocalizationRepository::class, 'getRecordTranslation')) {
            return GeneralUtility::makeInstance(LocalizationRepository::class)
                ->getRecordTranslation($table, $uid, $languageUid, (int)$backendUser->workspace)
                ?->toArray();
        }

        // TYPO3 12/13
        $translations = BackendUtility::getRecordLocalization($table, $uid, $languageUid);

        return is_array($translations) ? ($translations[0] ?? null) : null;
    }
}

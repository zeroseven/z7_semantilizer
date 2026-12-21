<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\ViewHelpers;

use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;
use Zeroseven\Semantilizer\Utility\TranslationUtility;

class AbstractHeadlineViewHelper extends AbstractTagBasedViewHelper
{
    protected ?BackendUserAuthentication $backendUser;
    protected array $dataAttributes;

    public function __construct()
    {
        parent::__construct();

        $this->backendUser = $GLOBALS['BE_USER'] ?? null;
        $this->dataAttributes = [];
    }

    public function initialize(): void
    {
        parent::initialize();

        // ViewHelper instances can be reused, so reset collected data
        $this->dataAttributes = [];
    }

    public function initializeArguments(): void
    {
        parent::initializeArguments();

        // Universal tag attributes (class, id, …) are passed through as arbitrary tag attributes since Fluid 2.15
        $this->registerArgument('content', 'string', 'Header content');
        $this->registerArgument('relationId', 'string', 'Relation identifier for child and sibling viewHelpers');
        $this->registerArgument('edit', 'string|array', 'Content edit setup (Example "{table:\'tt_content\', uid:data.uid, field:\'header_type\'}" or "tt_content:{data.uid}:header_type")');
    }

    protected function parseEditSetup(): ?array
    {
        $value = $this->arguments['edit'] ?? null;

        if (is_array($value)) {
            return [
                'table' => $value['table'] ?? null,
                'uid' => (int)($value['uid'] ?? 0),
                'field' => $value['field'] ?? null
            ];
        }

        if (is_string($value) && preg_match('/^(\w+):(\d+)(?::(\w+))?$/', $value, $matches)) {
            return [
                'table' => $matches[1],
                'uid' => (int)$matches[2],
                'field' => $matches[3] ?? null
            ];
        }

        return null;
    }

    protected function getEditSetup(): ?array
    {
        // Get values and assign them to the variables
        [$table, $uid, $field] = ($setup = $this->parseEditSetup()) ? array_values($setup) : [null, null, null];

        // Check backend user permissions
        if (!$table || !$uid || !$this->backendUser || !$this->backendUser->check('tables_modify', $table)) {
            return null;
        }

        // Get localized uid
        try {
            if (($languageUid = GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('language', 'id'))
                && ($localizedUid = TranslationUtility::getTranslatedRecord($table, $uid, (int)$languageUid, $this->backendUser)['uid'] ?? null)
            ) {
                $uid = (int)$localizedUid;
            }
        } catch (AspectNotFoundException $e) {
            return null;
        }

        // Check content permission
        if ($table === 'tt_content') {
            $typeField = $GLOBALS['TCA'][$table]['ctrl']['type'];
            $type = BackendUtility::getRecord($table, $uid, $typeField);

            if (empty($type) || !$this->backendUser->check('explicit_allowdeny', $table . ':' . $typeField . ':' . reset($type))) {
                return null;
            }
        }

        // Check field permissions
        if ($field && ($GLOBALS['TCA'][$table]['columns'][$field]['exclude'] ?? null) && !$this->backendUser->check('non_exclude_fields', $table . ':' . $field)) {
            $field = null;
        }

        // Return setup array
        return array_filter([
            'table' => $table,
            'uid' => $uid,
            'field' => $field
        ]);
    }

    protected function addSemantilizerData(array $data): void
    {
        $this->dataAttributes = array_merge($this->dataAttributes, $data);
    }

    protected function storeRelation($relationId, int $type): void
    {
        if (!is_array($GLOBALS['USER']['z7_semantilizer']['temp']['relations'] ?? null)) {
            $GLOBALS['USER']['z7_semantilizer']['temp']['relations'] = [];
        }

        $GLOBALS['USER']['z7_semantilizer']['temp']['relations'][$relationId] = $type;
    }

    protected function getRelation($relationId): ?int
    {
        return $GLOBALS['USER']['z7_semantilizer']['temp']['relations'][$relationId] ?? null;
    }

    protected function getRequest(): ?ServerRequestInterface
    {
        if ($this->renderingContext->hasAttribute(ServerRequestInterface::class)) {
            return $this->renderingContext->getAttribute(ServerRequestInterface::class);
        }

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        return $request instanceof ServerRequestInterface ? $request : null;
    }

    /**
     * The backend module sends a random token with each Semantilizer request. It is added to the edit setup, so the
     * backend module only accepts edit setups rendered for this request and ignores forged ones in the page content.
     */
    protected function getSemantilizerToken(ServerRequestInterface $request): ?string
    {
        $token = $request->getHeaderLine('X-Semantilizer');

        return preg_match('/^[a-f0-9]{32}$/', $token) ? $token : null;
    }

    protected function renderHeadline(int $type, ?string $relationId = null): string
    {
        // Set content or abort if empty. The "content" argument is not escaped by Fluid, so escape it here.
        // Child content has already been escaped by Fluid and may contain intended markup (e.g. links).
        $contentArgument = (string)($this->arguments['content'] ?? '');
        $content = $contentArgument !== ''
            ? htmlspecialchars($contentArgument, ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : (string)$this->renderChildren();

        if ($content = trim($content)) {
            $this->tag->setContent($content);
        } else {
            return '';
        }

        // Set header type (fallback to a "div" element)
        if (in_array($type, [1, 2, 3, 4, 5, 6], true)) {
            $this->tag->setTagName('h' . $type);
        } else {
            $this->tag->setTagName('div');
            $this->tag->addAttribute('data-heading', 'true');
        }

        // Store the relation for sibling and child viewHelpers
        $relationId ??= $this->arguments['relationId'] ?? null;
        if ($relationId !== null && $relationId !== '') {
            $this->addSemantilizerData(['relationId' => $relationId]);
            $this->storeRelation($relationId, $type);
        }

        // Add data attributes if the user is logged in and the Semantilizer has accessed the page
        $request = $this->getRequest();
        if ($this->backendUser && $request?->hasHeader('X-Semantilizer')) {
            if (($token = $this->getSemantilizerToken($request)) && ($editSetup = $this->getEditSetup())) {
                $this->addSemantilizerData($editSetup + ['token' => $token]);
            }

            if (!empty($this->dataAttributes)) {
                try {
                    $this->tag->addAttribute('data-semantilizer', json_encode($this->dataAttributes, JSON_THROW_ON_ERROR));
                } catch (JsonException $e) {
                }
            }
        }

        // Ciao …
        return $this->tag->render();
    }
}

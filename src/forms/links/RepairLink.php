<?php

namespace App\forms\links;

use App\forms\BaseForm;
use App\models;
use App\utils;
use Minz\Form;
use Minz\Translatable;
use Minz\Validable;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class RepairLink extends BaseForm
{
    use utils\Memoizer;

    #[Form\Field(transform: '\SpiderBits\Url::sanitize')]
    #[Validable\Presence(
        message: new Translatable('The link is required.'),
    )]
    #[Validable\Url(
        message: new Translatable('The link is invalid.'),
    )]
    public string $url = '';

    #[Form\Field]
    public bool $force_sync = false;

    #[Form\Field]
    public bool $mark_as_accessible = false;

    public function urlCleared(): string
    {
        return $this->memoize('url_cleared', fn(): string => \SpiderBits\ClearUrls::clear($this->url));
    }

    public function hasDetectedTrackers(): bool
    {
        return $this->url !== $this->urlCleared();
    }

    public function displayMarkAsAccessibleField(): bool
    {
        return $this->options->getBoolean('display_mark_as_accessible_field');
    }

    #[Validable\Check]
    public function checkUrlIsNotAlreadyOwned(): void
    {
        $link = $this->optionAs('link', models\Link::class);

        if ($this->url === $link->url) {
            return;
        }

        $url_is_already_owned = models\Link::existsBy([
            'owner_id' => $link->owner_id,
            'url_hash' => utils\Belt::hashUrl($this->url),
        ]);

        if (!$url_is_already_owned) {
            return;
        }

        if ($link->owner() instanceof models\TeamOwner) {
            $message = _('The organisation already has a link with this URL.');
        } else {
            $message = _('You already have a link with this URL.');
        }

        $this->addError('url', 'already_owned', $message);
    }
}

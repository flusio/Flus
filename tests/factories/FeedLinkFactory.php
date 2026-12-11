<?php

namespace tests\factories;

use App\models;

/**
 * Create links of feeds (owned by the system owner and always visible).
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class FeedLinkFactory extends LinkFactory
{
    public static function values(): array
    {
        return array_merge(parent::values(), [
            'owner_id' => fn(): string => models\SystemOwner::get()->id,
            'is_hidden' => false,
        ]);
    }
}

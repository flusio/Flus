<?php

namespace App\navigations;

/**
 * @author Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
abstract class BaseNavigation
{
    public function __construct(
        private string $current,
    ) {
    }

    abstract public function title(): string;

    public function isCurrent(Item $item): bool
    {
        return $item->key === $this->current;
    }

    /**
     * @return Element[]
     */
    abstract public function elements(): array;
}

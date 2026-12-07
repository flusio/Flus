<?php

namespace App\forms\traits;

use Minz\Errors;
use Minz\Form;
use Minz\Request;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait Redirectable
{
    #[Form\Field(bind: false)]
    public string $redirect_to = '';

    #[Form\OnHandleRequest]
    public function forceRedirectableRedirectTo(Request $request): void
    {
        $router = \Minz\Engine::router();
        if (!$this->redirect_to || !$router->isRedirectable($this->redirect_to)) {
            $this->redirect_to = $this->defaultRedirectTo();
        }
    }

    /**
     * Return the URL to redirect to if redirect_to is empty or invalid.
     *
     * The forms can redefine this method to change the default URL.
     */
    public function defaultRedirectTo(): string
    {
        return \Minz\Url::for('home');
    }

    public function isRedirectingTo(string $route_name): bool
    {
        $router = \Minz\Engine::router();
        try {
            [$route, $parameters] = $router->match('GET', $this->redirect_to);
            return $route['name'] === $route_name;
        } catch (Errors\RouteNotFoundError) {
            return false;
        }
    }
}

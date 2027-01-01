<?php

namespace App\controllers;

use App\auth;
use App\forms;
use App\mailers;
use App\models;
use App\services;
use Minz\Mailer;
use Minz\Request;
use Minz\Response;

/**
 * Handle the requests related to the registrations.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Registrations extends BaseController
{
    /**
     * Show the registration form.
     *
     * @request_param string email
     *     The email to prefill the form with.
     * @request_param string redirect_to
     *     The URL to redirect to once registered (onboarding by default).
     *
     * @response 302 /
     *     If the user is connected.
     * @response 302 /login
     *     If the registrations are closed.
     * @response 200
     *     On sucess.
     */
    public function new(Request $request): Response
    {
        if (auth\CurrentUser::get()) {
            return Response::redirect('home');
        }

        if (!\App\Configuration::areRegistrationsOpened()) {
            return Response::redirect('login');
        }

        $form = new forms\Registration([
            'email' => $request->parameters->getString('email', ''),
            'redirect_to' => $request->parameters->getString('redirect_to', ''),
        ]);

        $response = Response::ok('registrations/new.html.twig', [
            'form' => $form,
        ]);
        $this->setAltchaCSPHeaders($response);
        return $response;
    }

    /**
     * Create a user.
     *
     * @request_param string email
     * @request_param string username
     * @request_param string password
     * @request_param bool accept_terms
     * @request_param string altcha
     * @request_param string redirect_to
     * @request_param string csrf_token
     *
     * @response 302 /
     *     If the user is connected.
     * @response 302 /login
     *     If the registrations are closed.
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 :redirect_to
     *     On success (/onboarding by default).
     */
    public function create(Request $request): Response
    {
        if (auth\CurrentUser::get()) {
            return Response::redirect('home');
        }

        if (!\App\Configuration::areRegistrationsOpened()) {
            return Response::redirect('login');
        }

        $user = new models\User();
        $form = new forms\Registration(model: $user);
        $form->handleRequest($request);

        if (!$form->validate()) {
            $response = Response::badRequest('registrations/new.html.twig', [
                'form' => $form,
            ]);
            $this->setAltchaCSPHeaders($response);
            return $response;
        }

        $user = $form->model();
        $user->save();

        services\UserService::initializeData($user);

        // Initialize the validation token
        $validation_token = new models\Token(1, 'day', 16);
        $validation_token->save();

        $user->validation_token = $validation_token->token;
        $user->save();

        // Initialize the current session
        $session = auth\CurrentUser::createBrowserSession($user, $request);

        $mailer_job = new Mailer\Job();
        $mailer_job->performAsap(mailers\Users::class, 'sendAccountValidationEmail', $user->id);

        $response = Response::found($form->redirect_to);
        auth\SessionCookie::set($response, $session);
        return $response;
    }

    /**
     * Set the CSP headers required by the Altcha widget.
     *
     * Altcha runs its proof of work in workers created from blobs.
     *
     * The <style> element that Altcha injects doesn't need a dedicated
     * directive: it is allowed by the style-src set in the Application, which
     * permits 'unsafe-inline'.
     */
    public function setAltchaCSPHeaders(Response $response): void
    {
        if (\App\Configuration::$application['registration_captcha']) {
            $response->setContentSecurityPolicy('worker-src', "'self' blob:");
        }
    }
}

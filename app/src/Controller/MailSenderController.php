<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Controller;

use Psp\Lang;
use Psp\Mail\SystemMailbox;
use Psp\Mailer;
use Psp\Repository\MailSenders;
use Psp\Request;
use Psp\Response;
use Psp\Url;

/**
 * Addresses from which a user may send mail commands (account page), and
 * the public page that confirms an address with the link from the mail.
 */
final class MailSenderController extends Controller
{
    private const BACK = '/account#mail-commands';

    public function add(): void
    {
        $user = $this->user();
        $email = Request::post('email');
        $result = MailSenders::add($user, $email);
        if (is_string($result)) {
            $this->back(self::BACK, $result === 'exists' ? 'info' : 'error', 'senders.error_' . $result, ['email' => $email]);
        }
        [, $token] = $result;
        $this->sendConfirmation((string) $user['name'], $email, $token)
            ? $this->back(self::BACK, 'success', 'senders.added', ['email' => $email])
            : $this->back(self::BACK, 'warning', 'senders.added_mail_failed', ['email' => $email, 'error' => Mailer::$lastError]);
    }

    /**
     * Button in the account: adds the login address as a confirmed sender
     * (for accounts from before 0.9.2, or after the user removed it).
     */
    public function addLogin(): void
    {
        $user = $this->user();
        $email = (string) $user['email'];
        $result = MailSenders::addLogin($user);
        if (is_string($result)) {
            $this->back(self::BACK, $result === 'exists' ? 'info' : 'error', 'senders.error_' . $result, ['email' => $email]);
        }
        $this->back(self::BACK, 'success', 'senders.login_added', ['email' => $email]);
    }

    public function resend(int $id): void
    {
        $user = $this->user();
        $row = MailSenders::find((int) $user['id'], $id) ?? ErrorController::show(404);
        if ($row['confirmed_at'] !== null) {
            Response::redirect(self::BACK);
        }
        $email = MailSenders::address($row, $user, $this->secret());
        if ($email === '?') {
            $this->back(self::BACK, 'error', 'senders.error_unreadable');
        }
        $token = MailSenders::newConfirmToken($id, $email);
        $this->sendConfirmation((string) $user['name'], $email, $token)
            ? $this->back(self::BACK, 'success', 'senders.resent', ['email' => $email])
            : $this->back(self::BACK, 'error', 'senders.added_mail_failed', ['email' => $email, 'error' => Mailer::$lastError]);
    }

    /** Switches the DKIM check of one address on or off. */
    public function dkim(int $id): void
    {
        $user = $this->user();
        $row = MailSenders::find((int) $user['id'], $id) ?? ErrorController::show(404);
        $on = Request::postBool('dkim');
        MailSenders::setDkim((int) $user['id'], $id, $on);
        $this->back(self::BACK, $on ? 'success' : 'warning', $on ? 'senders.dkim_on' : 'senders.dkim_off', ['email' => MailSenders::address($row, $user, $this->secret())]);
    }

    public function delete(int $id): void
    {
        $user = $this->user();
        $row = MailSenders::find((int) $user['id'], $id) ?? ErrorController::show(404);
        $email = MailSenders::address($row, $user, $this->secret());
        MailSenders::delete((int) $user['id'], $id);
        $this->back(self::BACK, 'success', 'senders.deleted', ['email' => $email]);
    }

    /**
     * Public: the link from the mail, /mail-sender/confirm#t=<token>. The
     * token stands after "#", so it is never sent in the address and
     * appears in no server log; a small script posts it to check().
     * Links from before 0.8.1 carry it as ?t=<token>.
     */
    public function confirmForm(): void
    {
        Response::noStore();
        $token = Request::query('t');
        if ($token === '') {
            $this->publicPage('senders/confirm', [
                'row' => null, 'token' => '', 'done' => false, 'pending' => true,
                'scripts' => ['js/sender-confirm.js'],
            ]);
        }
        $this->showConfirm($token);
    }

    /** Public: shows what the link confirms, with a button (no cookie). */
    public function check(): void
    {
        Response::noStore();
        $this->showConfirm(Request::post('t'));
    }

    private function showConfirm(string $token): never
    {
        $row = MailSenders::findByToken($token);
        if ($row !== null) {
            self::ownerLang((string) $row['user_lang']);
        }
        // This page answers a form (/check); the language switch reloads the
        // link page instead, the script passes the token on after "#".
        $this->publicPage('senders/confirm', [
            'row' => $row, 'token' => $token, 'done' => false, 'langPath' => '/mail-sender/confirm',
        ], $row === null ? 404 : 200);
    }

    public function confirm(): void
    {
        Response::noStore();
        $row = MailSenders::confirm(Request::post('t'));
        if ($row !== null) {
            self::ownerLang((string) $row['user_lang']);
        }
        $this->publicPage('senders/confirm', [
            'row'      => $row,
            'token'    => '',
            'done'     => $row !== null,
            'address'  => SystemMailbox::address(),
            // The link is used up: switching the language would only show
            // "invalid link", so the switch is hidden on the done page.
            'hideLang' => $row !== null,
        ], $row === null ? 404 : 200);
    }

    /**
     * The page speaks the owner's language, unless the visitor chose one
     * with the language switch (?lang=).
     */
    private static function ownerLang(string $code): void
    {
        if (!in_array(Request::query('lang'), Lang::available(), true)) {
            Lang::set($code);
        }
    }

    private function sendConfirmation(string $name, string $email, string $token): bool
    {
        $url = Url::to('/mail-sender/confirm', [], true) . '#t=' . $token;
        return Mailer::send($email, Lang::t('mail.sender.subject'), [
            Lang::t('mail.sender.intro', ['name' => $name !== '' ? $name : Lang::t('mail.sender.someone')]),
            Lang::t('mail.sender.validity'),
            Lang::t('mail.sender.ignore'),
        ], ['button' => [Lang::t('mail.sender.button'), $url]]);
    }
}

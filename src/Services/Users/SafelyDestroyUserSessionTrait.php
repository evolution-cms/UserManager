<?php

namespace EvolutionCMS\UserManager\Services\Users;

/** Removes authentication state for one context without destroying unrelated session data. */
trait SafelyDestroyUserSessionTrait
{
    private $userSessionFields = [
        'Shortname',
        'Fullname',
        'Email',
        'Validated',
        'InternalKey',
        'Failedlogins',
        'Lastlogin',
        'Logincount',
        'Role',
        'Permissions',
        'Docgroups',
        'Token',
    ];

    /**
     * Clears this context's identity and, for manager logout, its CSRF credential.
     * Web-context logout must not invalidate a still-authenticated manager session.
     *
     * @return void
     */
    protected function safelyDestroyUserSession()
    {
        if ($this->sessionDisabled()) {
            return;
        }

        foreach ($this->userSessionFields as $field) {
            unset($_SESSION[$this->context . $field]);
        }
        if ($this->context === 'mgr') {
            unset($_SESSION['_token']);
        }
    }

    /**
     * Whether this request runs without a session: login writes none and logout clears none.
     * EvoSessionProxy::disabled() exists from Evolution CMS 3.5.9. NO_SESSION removes the front-end session
     * only, and `define('NO_SESSION', false)` keeps it: older cores get the same reading of the constant.
     */
    protected function sessionDisabled(): bool
    {
        if (class_exists('EvoSessionProxy', false) && method_exists('EvoSessionProxy', 'disabled')) {
            return \EvoSessionProxy::disabled();
        }

        return defined('NO_SESSION') && NO_SESSION && !(defined('IN_MANAGER_MODE') && IN_MANAGER_MODE);
    }
}

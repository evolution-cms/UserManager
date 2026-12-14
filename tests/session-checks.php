<?php
/**
 * Login and logout read one session check (SafelyDestroyUserSessionTrait::sessionDisabled()).
 *
 * Run: php tests/session-checks.php. Constants are process-global, so every case runs in a PHP process of
 * its own. Exits 1 on the first case that differs.
 */

if (($argv[1] ?? '') === 'case') {
    // argv: case <NO_SESSION: 1|0|-> <manager: 1|0> <core: proxy|old> <context: mgr|web>
    [, , $noSession, $manager, $core, $context] = $argv;
    if ($noSession !== '-') {
        define('NO_SESSION', $noSession === '1');
    }
    define('IN_MANAGER_MODE', $manager === '1');
    if ($core === 'proxy') {
        // EvoSessionProxy::disabled() of Evolution CMS 3.5.9+
        eval('final class EvoSessionProxy { public static function disabled(): bool {'
            . ' return defined("NO_SESSION") && NO_SESSION && !(defined("IN_MANAGER_MODE") && IN_MANAGER_MODE); } }');
    }
    require dirname(__DIR__) . '/src/Services/Users/SafelyDestroyUserSessionTrait.php';

    $logout = new class($context) {
        use EvolutionCMS\UserManager\Services\Users\SafelyDestroyUserSessionTrait;

        public function __construct(private string $context) {}

        public function run(): array
        {
            $this->safelyDestroyUserSession();

            return ['disabled' => $this->sessionDisabled(), 'session' => $_SESSION];
        }
    };
    $_SESSION = ['mgrValidated' => 1, 'webValidated' => 1, '_token' => 't'];
    echo json_encode($logout->run());
    exit;
}

$failures = 0;
$check = static function (string $name, array $args, bool $disabled, array $session) use (&$failures): void {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' case ' . implode(' ', array_map('escapeshellarg', $args));
    $got = json_decode((string) shell_exec($command), true);
    $expected = ['disabled' => $disabled, 'session' => $session];
    if ($got !== $expected) {
        $failures++;
        echo "FAIL $name\n  expected " . json_encode($expected) . "\n  got      " . json_encode($got) . "\n";
    } else {
        echo "ok   $name\n";
    }
};

$all = ['mgrValidated' => 1, 'webValidated' => 1, '_token' => 't'];
foreach (['proxy', 'old'] as $core) {
    // NO_SESSION takes the session away from the front end only: there login writes none and logout has none to clear
    $check("$core: front-end logout under NO_SESSION clears nothing", ['1', '0', $core, 'web'], true, $all);
    // a site that keeps NO_SESSION defined but false has its session: a front-end logout must end the web login
    $check("$core: front-end logout with NO_SESSION false ends the web login", ['0', '0', $core, 'web'], false, ['mgrValidated' => 1, '_token' => 't']);
    $check("$core: front-end logout without NO_SESSION ends the web login", ['-', '0', $core, 'web'], false, ['mgrValidated' => 1, '_token' => 't']);
    // the manager keeps its session under NO_SESSION, and its logout clears it with the CSRF token
    $check("$core: manager logout under NO_SESSION ends the manager login", ['1', '1', $core, 'mgr'], false, ['webValidated' => 1]);
}

$login = (string) file_get_contents(dirname(__DIR__) . '/src/Services/Users/UserLogin.php');
if (!str_contains($login, 'if (!$this->sessionDisabled()) {') || str_contains($login, "defined('NO_SESSION')")) {
    $failures++;
    echo "FAIL login writes the session on the same check\n";
} else {
    echo "ok   login writes the session on the same check\n";
}

exit($failures > 0 ? 1 : 0);

<?php
// Note4ALL test fixture (tests/check-origin.sh): never install on a real server.
declare(strict_types=1);
namespace OCA\N4aProbe\AppInfo;

use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Authentication\IApacheBackend;
use OCP\IUserManager;
use OCP\UserInterface;

/**
 * Simulates an SSO backend that logs users in through OC_User::loginWithApache, as user_saml does (its UserBackend
 * is an IApacheBackend; isSessionActive() is true once the SAML/SSO session exists). Here the "SSO session" is a
 * host-only cookie n4aprobe_sso=<uid>, standing for an IdP session established by a silent SSO round trip.
 */
class ProbeBackend implements UserInterface, IApacheBackend {
	public function implementsActions($actions) { return false; }
	public function deleteUser($uid) { return false; }
	public function getUsers($search = '', $limit = null, $offset = null) { return []; }
	public function userExists($uid) { return false; }
	public function getDisplayName($uid) { return (string)$uid; }
	public function getDisplayNames($search = '', $limit = null, $offset = null) { return []; }
	public function hasUserListings() { return false; }
	public function isSessionActive(): bool { return isset($_COOKIE['n4aprobe_sso']) && $_COOKIE['n4aprobe_sso'] !== ''; }
	public function getLogoutUrl(): string { return ''; }
	public function getLogoutAttribute(): string { return ''; }
	public function getCurrentUserId(): string { return (string)($_COOKIE['n4aprobe_sso'] ?? ''); }
}

class Application extends App implements IBootstrap {
	public function __construct() { parent::__construct('n4aprobe'); }
	public function register(IRegistrationContext $context): void {}
	public function boot(IBootContext $context): void {
		$context->getServerContainer()->get(IUserManager::class)->registerBackend(new ProbeBackend());
	}
}

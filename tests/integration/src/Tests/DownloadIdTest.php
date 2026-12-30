<?php
/**
 * @package   AkeebaReleaseSystem
 * @copyright Copyright (c)2010-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\ARS\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\ARS\IntegrationTest\AbstractE2ETestCase;
use Akeeba\ARS\IntegrationTest\Engine\Response;
use Akeeba\ARS\IntegrationTest\Engine\Surfer;
use PHPUnit\Framework\Attributes\Group;

/**
 * Appending `&dlid=<id>` to a download request logs a guest in for the duration of that request —
 * `ItemModel::loginUser()` reads it, resolves it with `getUserFromDownloadID()`, and fakes a login
 * response for whichever user owns it. Every case here downloads `restrictedFile`, which needs the
 * ARS Subscribers view level, as a guest with only the `dlid` query parameter to authenticate.
 *
 * @since 7.5.0
 */
#[Group('download')]
#[Group('authorisation')]
class DownloadIdTest extends AbstractE2ETestCase
{
	/**
	 * The subscriber's own primary Download ID authenticates them and they can download a file gated
	 * on the Subscribers view level.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testPrimaryDownloadIdAuthorisesTheRestrictedFile(): void
	{
		$response = $this->downloadRestrictedFileWithDlid(static::$fixtures->dlid('subscriber'));

		$this->assertStatus(200, $response, "The subscriber's own primary Download ID did not authorise the download.");
		$this->assertBodyContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The download was reported as successful but the file contents are missing.'
		);
	}

	/**
	 * A secondary Download ID, in the `userid:dlid` form, also authorises the download.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testSecondaryDownloadIdInUseridPrefixedFormAuthorisesTheRestrictedFile(): void
	{
		$dlid     = static::$fixtures->userId('subscriber') . ':' . static::$fixtures->dlid('subscriberSecondary');
		$response = $this->downloadRestrictedFileWithDlid($dlid);

		$this->assertStatus(200, $response, "The subscriber's userid-prefixed secondary Download ID did not authorise the download.");
		$this->assertBodyContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The download was reported as successful but the file contents are missing.'
		);
	}

	/**
	 * The SAME secondary Download ID, without its `userid:` prefix, does NOT authorise the download.
	 *
	 * `getUserFromDownloadID()` looks up a bare (unprefixed) Download ID as `primary = 1`. The
	 * secondary label is stored with `primary = 0`, so the lookup finds no matching row and the
	 * request is refused — confirmed empirically (HTTP 403, no bytes), not inferred from the model.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testSecondaryDownloadIdWithoutItsUseridPrefixIsRefused(): void
	{
		$response = $this->downloadRestrictedFileWithDlid(static::$fixtures->dlid('subscriberSecondary'));

		$this->assertRefused($this->guest(), $response, 'A secondary Download ID authorised a download without its owning userid prefix.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);
	}

	/**
	 * An unpublished (revoked) Download ID does not authenticate anybody.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testRevokedDownloadIdIsRefused(): void
	{
		$response = $this->downloadRestrictedFileWithDlid(static::$fixtures->dlid('subscriberRevoked'));

		$this->assertRefused($this->guest(), $response, 'A revoked (unpublished) Download ID authorised a download.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);
	}

	/**
	 * The `client` Download ID is valid and belongs to a real, published label — so `loginUser()`
	 * really does log the guest in as `client` — but `client` does not hold the ARS Subscribers view
	 * level, so the subsequent access-control check in `ControllerCRIAccessTrait` still refuses the
	 * download. Authentication and authorisation are different things, and this is the case that
	 * proves it.
	 *
	 * Proven, not asserted: the download log row for this attempt (`#__ars_log`, populated by
	 * `LogTable::onBeforeCheck()` from the CURRENT identity, which is written before
	 * `ItemModel::logoutUser()` un-does the fake login) carries `client`'s own user id, not 0/guest —
	 * unlike the same log row for a Download ID that never matches anybody at all (see
	 * {@see testSyntacticallyValidButUnknownDownloadIdIsRefused()}). That is the observable difference
	 * between "authenticated, then refused" and "never authenticated".
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testClientDownloadIdAuthenticatesButIsNotAuthorised(): void
	{
		$itemId   = static::$fixtures->itemId('restrictedFile');
		$response = $this->downloadRestrictedFileWithDlid(static::$fixtures->dlid('client'));

		$this->assertRefused($this->guest(), $response, "The client's Download ID authorised a download it should not have access to.");
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);

		$logRow = $this->db()->row(
			'SELECT `user_id` FROM `#__ars_log` WHERE `item_id` = ? ORDER BY `id` DESC LIMIT 1',
			[$itemId]
		);

		$this->assertIsArray($logRow, 'No download-attempt log row was written for the client Download ID attempt.');
		$this->assertSame(
			static::$fixtures->userId('client'),
			(int) $logRow['user_id'],
			"The failed-download log entry was not attributed to 'client', so loginUser() did not actually "
			. 'authenticate them before the access check refused the download.'
		);
	}

	/**
	 * A syntactically valid but unknown Download ID never matches anybody, so `loginUser()` never logs
	 * anybody in (the log row for the attempt carries user id 0, i.e. guest) and the download is
	 * refused.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testSyntacticallyValidButUnknownDownloadIdIsRefused(): void
	{
		$itemId   = static::$fixtures->itemId('restrictedFile');
		$response = $this->downloadRestrictedFileWithDlid(str_repeat('a', 32));

		$this->assertRefused($this->guest(), $response, 'A syntactically valid but unknown Download ID authorised a download.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);

		$logRow = $this->db()->row(
			'SELECT `user_id` FROM `#__ars_log` WHERE `item_id` = ? ORDER BY `id` DESC LIMIT 1',
			[$itemId]
		);

		$this->assertIsArray($logRow, 'No download-attempt log row was written for the unknown Download ID attempt.');
		$this->assertSame(
			0,
			(int) $logRow['user_id'],
			'An unknown Download ID left a log entry attributed to a real user, so it authenticated somebody it should not have.'
		);
	}

	/**
	 * The `other` user's Download ID, paired with `subscriber`'s user id, does not authorise the
	 * download: the label lookup requires the dlid AND the user id to belong to the SAME record.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testAnotherUsersDownloadIdPairedWithADifferentUseridIsRefused(): void
	{
		$dlid     = static::$fixtures->userId('subscriber') . ':' . static::$fixtures->dlid('other');
		$response = $this->downloadRestrictedFileWithDlid($dlid);

		$this->assertRefused($this->guest(), $response, "Another user's Download ID, paired with a different user's id, authorised a download.");
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);
	}

	/**
	 * A too-short Download ID is refused.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testTooShortDownloadIdIsRefused(): void
	{
		$response = $this->downloadRestrictedFileWithDlid('abc123');

		$this->assertRefused($this->guest(), $response, 'A too-short Download ID authorised a download.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);
	}

	/**
	 * An empty Download ID is refused (and simply ignored — `loginUser()` treats it as "no dlid at
	 * all", so the request proceeds as an ordinary anonymous guest download).
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testEmptyDownloadIdIsRefused(): void
	{
		$response = $this->downloadRestrictedFileWithDlid('');

		$this->assertRefused($this->guest(), $response, 'An empty Download ID authorised a download.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);
	}

	/**
	 * A bogus, non-numeric-looking `userid:` prefix is refused rather than causing an error. Note that
	 * `reformatDownloadID()` casts the prefix with `(int) $parts[0]`, so a non-numeric prefix such as
	 * `bogus:<dlid>` is silently coerced to user id 0, not rejected outright — either way, the record
	 * lookup for user id 0 (or an unrelated numeric id) finds nothing and the download is refused.
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testBogusUseridPrefixIsRefused(): void
	{
		$dlid     = '999999:' . static::$fixtures->dlid('subscriber');
		$response = $this->downloadRestrictedFileWithDlid($dlid);

		$this->assertRefused($this->guest(), $response, 'A bogus userid: prefix authorised a download.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);
	}

	/**
	 * An add-on Download ID issued before its owner was moved here from another site still works when a plugin
	 * knows which user the user ID in front of it stands for (`onARSResolveDownloadID`).
	 *
	 * @return  void
	 * @since   7.5.3
	 */
	public function testAddonDownloadIdWithAUserIdAPluginResolvesAuthorisesTheRestrictedFile(): void
	{
		$this->withResolverPlugin(
			['900001' => static::$fixtures->userId('subscriber')],
			function () {
				$response = $this->downloadRestrictedFileWithDlid('900001:' . static::$fixtures->dlid('subscriberSecondary'));

				$this->assertStatus(200, $response, 'An add-on Download ID with a user ID a plugin resolves was refused.');
				$this->assertBodyContains(static::$fixtures->file('restrictedFile')['sentinel'], $response);

				// The Download ID as it is shown now works too
				$current = static::$fixtures->userId('subscriber') . ':' . static::$fixtures->dlid('subscriberSecondary');
				$this->assertStatus(200, $this->downloadRestrictedFileWithDlid($current));
			}
		);
	}

	/**
	 * A plugin only corrects the user ID. It never makes a Download ID work which is not a published add-on of the very
	 * user it names.
	 *
	 * @return  void
	 * @since   7.5.3
	 */
	public function testAPluginResolvingTheUserIdDoesNotAuthoriseAnythingElse(): void
	{
		$subscriber = static::$fixtures->userId('subscriber');
		$secondary  = static::$fixtures->dlid('subscriberSecondary');

		$this->withResolverPlugin(
			[
				'900001' => $subscriber,
				'900002' => static::$fixtures->userId('other'),
				'900003' => 0,
				'900004' => 999999,
				(string) $subscriber => static::$fixtures->userId('other'),
			],
			function () use ($subscriber, $secondary) {
				$refused = [
					'a user ID no plugin knows'          => '900009:' . $secondary,
					"another user's ID"                  => '900002:' . $secondary,
					'a plugin answering with no user'    => '900003:' . $secondary,
					'a plugin answering a missing user'  => '900004:' . $secondary,
					'a revoked Download ID'              => '900001:' . static::$fixtures->dlid('subscriberRevoked'),
					"another user's Download ID"         => '900001:' . static::$fixtures->dlid('other'),
					"the user's primary Download ID"     => '900001:' . static::$fixtures->dlid('subscriber'),
					'an unknown Download ID'             => '900001:' . str_repeat('a', 32),
				];

				foreach ($refused as $case => $dlid)
				{
					$response = $this->downloadRestrictedFileWithDlid($dlid);

					$this->assertRefused($this->guest(), $response, sprintf('The download was authorised for %s.', $case));
					$this->assertBodyNotContains(static::$fixtures->file('restrictedFile')['sentinel'], $response);
				}

				// The plugin has another answer for the subscriber's own user ID, but is not asked: that one matches
				$this->assertStatus(200, $this->downloadRestrictedFileWithDlid($subscriber . ':' . $secondary));
			}
		);
	}

	/**
	 * A Download ID with a resolved user ID identifies its owner, whose access still decides.
	 *
	 * @return  void
	 * @since   7.5.3
	 */
	public function testResolvedUserWithoutAccessIsIdentifiedButRefused(): void
	{
		$itemId = static::$fixtures->itemId('restrictedFile');
		$client = static::$fixtures->userId('client');
		$dlid   = str_repeat('c', 32);

		$labelId = $this->db()->insert('#__ars_dlidlabels', [
			'user_id'   => $client,
			'primary'   => 0,
			'title'     => 'Issued on another site',
			'dlid'      => $dlid,
			'published' => 1,
		]);

		try
		{
			$this->withResolverPlugin(
				['900005' => $client],
				function () use ($dlid, $itemId, $client) {
					$response = $this->downloadRestrictedFileWithDlid('900005:' . $dlid);

					$this->assertRefused($this->guest(), $response, 'A resolved user without access could download.');
					$this->assertSame(
						$client,
						(int) $this->db()->value(
							'SELECT `user_id` FROM `#__ars_log` WHERE `item_id` = ? ORDER BY `id` DESC LIMIT 1',
							[$itemId]
						),
						'The refusal was not logged against the resolved user.'
					);
				}
			);
		}
		finally
		{
			$this->db()->query('DELETE FROM `#__ars_dlidlabels` WHERE `id` = ?', [$labelId]);
		}
	}

	/**
	 * A Download ID does not leak a category the owning user cannot see. The subscriber's Download ID
	 * authorises `restrictedFile` (Subscribers view level) but must not reach into `secretFile`
	 * (Secret view level, which the subscriber does not hold).
	 *
	 * @return  void
	 * @since   7.5.0
	 */
	public function testSubscriberDownloadIdDoesNotLeakTheSecretCategory(): void
	{
		$guest    = $this->guest();
		$itemId   = static::$fixtures->itemId('secretFile');
		$response = $guest->get($this->siteUrl([
			'view'    => 'item',
			'task'    => 'download',
			'format'  => 'raw',
			'item_id' => $itemId,
			'dlid'    => static::$fixtures->dlid('subscriber'),
		]));

		$this->assertRefused($guest, $response, "The subscriber's Download ID reached into the secret category.");
		$this->assertBodyNotContains(
			static::$fixtures->file('secretFile')['sentinel'],
			$response,
			'The request was refused, but the secret file contents came back anyway.'
		);
	}

	/**
	 * A refused `update.download` is refused properly: HTTP 403, not a crash in the denial logger, no file
	 * bytes, and a log entry for the denial (gh-255).
	 *
	 * @return  void
	 * @since   7.5.2
	 */
	public function testDeniedUpdateStreamDownloadIsRefusedWith403AndLogged(): void
	{
		$itemId    = static::$fixtures->itemId('restrictedFile');
		$lastLogId = (int) ($this->db()->row('SELECT MAX(`id`) AS `id` FROM `#__ars_log`')['id'] ?? 0);
		$response  = $this->downloadRestrictedStreamWithDlid($this->guest(), static::$fixtures->dlid('client'));

		$this->assertStatus(403, $response, 'A refused update stream download did not answer with HTTP 403.');
		$this->assertBodyNotContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The request was refused, but the file contents came back anyway.'
		);

		$logRow = $this->db()->row(
			'SELECT `user_id`, `authorized` FROM `#__ars_log` WHERE `item_id` = ? AND `id` > ? ORDER BY `id` DESC LIMIT 1',
			[$itemId, $lastLogId]
		);

		$this->assertIsArray($logRow, 'No download log entry was written for the refused update stream download.');
		$this->assertSame(0, (int) $logRow['authorized'], 'The refused download was not logged as a denial.');
		$this->assertSame(
			static::$fixtures->userId('client'),
			(int) $logRow['user_id'],
			'The denial was not attributed to the owner of the Download ID.'
		);
	}

	/**
	 * A Download ID authenticates one request only. After a refused `update.download` the session cookie
	 * from that response must not be logged in as the Download ID's owner (gh-255).
	 *
	 * @return  void
	 * @since   7.5.2
	 */
	public function testDeniedUpdateStreamDownloadLeavesNoLoggedInSession(): void
	{
		$surfer = $this->guest();

		$this->downloadRestrictedStreamWithDlid($surfer, static::$fixtures->dlid('client'));

		$this->assertSessionIsGuest($surfer);
	}

	/**
	 * The allowed counterpart: `update.download` serves the file to an entitled Download ID, and does not
	 * leave a logged-in session behind either.
	 *
	 * @return  void
	 * @since   7.5.2
	 */
	public function testAllowedUpdateStreamDownloadServesTheFileAndLeavesNoLoggedInSession(): void
	{
		$surfer   = $this->guest();
		$response = $this->downloadRestrictedStreamWithDlid($surfer, static::$fixtures->dlid('subscriber'));

		$this->assertStatus(200, $response, 'An entitled Download ID could not download through the update stream.');
		$this->assertBodyContains(
			static::$fixtures->file('restrictedFile')['sentinel'],
			$response,
			'The download was reported as successful but the file contents are missing.'
		);
		$this->assertSessionIsGuest($surfer);
	}

	/**
	 * Hanging up in the middle of a download must not leave the session cookie logged in as the Download
	 * ID's owner. PHP normally stops the script when the client goes away, which would skip the logout.
	 *
	 * @return  void
	 * @since   7.5.2
	 */
	public function testInterruptedDownloadLeavesNoLoggedInSession(): void
	{
		$path = static::$config->getSiteRoot() . '/' . static::$fixtures->file('publicFile')['relative'];

		clearstatcache();
		$originalSize = filesize($path);

		// The file must be far bigger than every buffer between PHP and us, so we hang up while it is being sent.
		$this->resizeFile($path, 256 * 1048576);

		try
		{
			$surfer   = $this->guest();
			$response = $surfer->getAndDisconnect($this->siteUrl([
				'view'    => 'item',
				'task'    => 'download',
				'format'  => 'raw',
				'item_id' => static::$fixtures->itemId('publicFile'),
				'dlid'    => static::$fixtures->dlid('client'),
			]));

			$this->assertStatus(200, $response, 'The download did not start, so there was nothing to interrupt.');
			$this->assertNotNull($response->error, 'The download completed; it was not interrupted.');

			// Give the server a moment to notice that we are gone and finish the request.
			sleep(3);

			$this->assertSessionIsGuest($surfer);
		}
		finally
		{
			$this->resizeFile($path, $originalSize);
		}
	}

	/**
	 * Run a test with a plugin installed which answers `onARSResolveDownloadID` from a list.
	 *
	 * @param   array     $userIds  User ID in the request => the user ID the plugin answers with.
	 * @param   callable  $test     The test to run.
	 *
	 * @return  void
	 * @since   7.5.3
	 */
	private function withResolverPlugin(array $userIds, callable $test): void
	{
		$group  = static::$config->getSiteRoot() . '/plugins/ars';
		$plugin = $group . '/e2eresolver';

		$this->assertDirectoryDoesNotExist($group, 'The site already has a plugin in the ars group.');
		mkdir($plugin . '/services', 0777, true);

		// One class without a name, so that Joomla's namespace map does not have to know the plugin
		file_put_contents($plugin . '/services/provider.php', <<<'PHP'
			<?php
			defined('_JEXEC') || die;

			use Akeeba\Component\ARS\Site\Event\ResolveDownloadIDEvent;
			use Joomla\CMS\Extension\PluginInterface;
			use Joomla\CMS\Plugin\CMSPlugin;
			use Joomla\CMS\Plugin\PluginHelper;
			use Joomla\DI\Container;
			use Joomla\DI\ServiceProviderInterface;
			use Joomla\Event\SubscriberInterface;

			return new class implements ServiceProviderInterface {
				public function register(Container $container)
				{
					$container->set(
						PluginInterface::class,
						fn() => new class ((array) PluginHelper::getPlugin('ars', 'e2eresolver')) extends CMSPlugin implements SubscriberInterface {
							public static function getSubscribedEvents(): array
							{
								return ['onARSResolveDownloadID' => 'resolve'];
							}

							public function resolve(ResolveDownloadIDEvent $event): void
							{
								$userId = $this->params->get('u' . $event->getUserId());

								if ($userId !== null)
								{
									$event->resolveTo((int) $userId);
								}
							}
						}
					);
				}
			};
			PHP
		);

		$params = [];

		foreach ($userIds as $sent => $userId)
		{
			$params['u' . $sent] = $userId;
		}

		$extensionId = $this->db()->insert('#__extensions', [
			'name'           => 'plg_ars_e2eresolver',
			'type'           => 'plugin',
			'element'        => 'e2eresolver',
			'folder'         => 'ars',
			'client_id'      => 0,
			'enabled'        => 1,
			'access'         => 1,
			'manifest_cache' => '{}',
			'params'         => json_encode($params),
			'custom_data'    => '',
		]);

		try
		{
			$test();
		}
		finally
		{
			$this->db()->query('DELETE FROM `#__extensions` WHERE `extension_id` = ?', [$extensionId]);
			unlink($plugin . '/services/provider.php');
			rmdir($plugin . '/services');
			rmdir($plugin);
			rmdir($group);
		}
	}

	/**
	 * Grow or shrink a file in place, keeping the content which fits in the new size.
	 *
	 * @param   string  $path  The file to resize.
	 * @param   int     $size  The new size in bytes.
	 *
	 * @return  void
	 * @since   7.5.2
	 */
	private function resizeFile(string $path, int $size): void
	{
		$handle = fopen($path, 'r+');

		$this->assertNotFalse($handle, sprintf('Could not open %s.', $path));
		$this->assertTrue(ftruncate($handle, $size), sprintf('Could not resize %s.', $path));

		fclose($handle);
		clearstatcache();
	}

	/**
	 * Download the latest file of the restricted update stream, with a `dlid` query parameter.
	 *
	 * @param   Surfer  $surfer  The browser session making the request.
	 * @param   string  $dlid    The Download ID to send.
	 *
	 * @return  Response
	 * @since   7.5.2
	 */
	private function downloadRestrictedStreamWithDlid(Surfer $surfer, string $dlid): Response
	{
		return $surfer->get($this->siteUrl([
			'view'   => 'update',
			'task'   => 'download',
			'format' => 'raw',
			'id'     => static::$fixtures->updateStreamId('restrictedStream'),
			'dlid'   => $dlid,
		]));
	}

	/**
	 * Assert that a surfer's cookies, sent without any Download ID, belong to a guest.
	 *
	 * @param   Surfer  $surfer  The browser session to check.
	 *
	 * @return  void
	 * @since   7.5.2
	 */
	private function assertSessionIsGuest(Surfer $surfer): void
	{
		$identity = $this->session->probeIdentity($surfer);

		$this->assertIsArray($identity, 'The identity probe did not answer.');
		$this->assertTrue(
			$identity['guest'],
			sprintf('The session was left logged in as "%s".', $identity['username'])
		);
	}

	/**
	 * Download `restrictedFile` as a guest, with a `dlid` query parameter.
	 *
	 * @param   string  $dlid  The Download ID (or garbage) to send.
	 *
	 * @return  Response
	 * @since   7.5.0
	 */
	private function downloadRestrictedFileWithDlid(string $dlid): Response
	{
		$itemId = static::$fixtures->itemId('restrictedFile');

		return $this->guest()->get($this->siteUrl([
			'view'    => 'item',
			'task'    => 'download',
			'format'  => 'raw',
			'item_id' => $itemId,
			'dlid'    => $dlid,
		]));
	}
}

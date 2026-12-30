<?php
/**
 * @package   AkeebaReleaseSystem
 * @copyright Copyright (c)2010-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\ARS\Site\Event;

defined('_JEXEC') || die;

use Joomla\Event\Event;

/**
 * Raised as `onARSResolveDownloadID` when no published add-on Download ID matches the one in the request.
 *
 * An add-on Download ID is sent as `userid:downloadid`. When users were moved here from another site and got new user
 * IDs, their sites keep sending the old one. A plugin which knows the user's ID on this site passes it to
 * {@see resolveTo()}, and ARS looks the Download ID up again with it. The Download ID must still be a published add-on
 * of that user: a plugin can correct the user ID, but it cannot make any other Download ID work.
 */
class ResolveDownloadIDEvent extends Event
{
	public const NAME = 'onARSResolveDownloadID';

	private ?int $resolvedUserId = null;

	public function __construct(int $userId, string $downloadId)
	{
		parent::__construct(self::NAME, ['userId' => $userId, 'downloadId' => $downloadId]);
	}

	/**
	 * The user ID in front of the Download ID, as it was sent.
	 */
	public function getUserId(): int
	{
		return $this->getArgument('userId');
	}

	/**
	 * The Download ID, without the user ID.
	 */
	public function getDownloadId(): string
	{
		return $this->getArgument('downloadId');
	}

	/**
	 * Look the Download ID up again as this user's. Anything but a positive user ID is ignored.
	 */
	public function resolveTo(int $userId): void
	{
		if ($userId <= 0)
		{
			return;
		}

		$this->resolvedUserId = $userId;

		$this->stopPropagation();
	}

	public function getResolvedUserId(): ?int
	{
		return $this->resolvedUserId;
	}
}

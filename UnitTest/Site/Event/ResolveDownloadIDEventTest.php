<?php
/**
 * @package   AkeebaReleaseSystem
 * @copyright Copyright (c)2010-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\ARS\UnitTest\Site\Event;

defined('_JEXEC') || die;

use Akeeba\Component\ARS\Site\Event\ResolveDownloadIDEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResolveDownloadIDEvent::class)]
class ResolveDownloadIDEventTest extends TestCase
{
	public function testCarriesTheDownloadIdAsSentAndIsUnresolved(): void
	{
		$event = new ResolveDownloadIDEvent(42, str_repeat('a', 32));

		$this->assertSame('onARSResolveDownloadID', $event->getName());
		$this->assertSame(42, $event->getUserId());
		$this->assertSame(str_repeat('a', 32), $event->getDownloadId());
		$this->assertNull($event->getResolvedUserId());
		$this->assertFalse($event->isStopped());
	}

	public function testResolvingRecordsTheUserAndStopsPropagation(): void
	{
		$event = new ResolveDownloadIDEvent(42, str_repeat('a', 32));

		$event->resolveTo(7);

		$this->assertSame(7, $event->getResolvedUserId());
		$this->assertSame(42, $event->getUserId());
		$this->assertTrue($event->isStopped());
	}

	#[TestWith([0])]
	#[TestWith([-7])]
	public function testAnythingButAPositiveUserIdIsIgnored(int $userId): void
	{
		$event = new ResolveDownloadIDEvent(42, str_repeat('a', 32));

		$event->resolveTo($userId);

		$this->assertNull($event->getResolvedUserId());
		$this->assertFalse($event->isStopped());
	}
}

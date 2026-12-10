<?php

declare(strict_types=1);
/**
 * @copyright Copyright (c) 2019 Robin Appelman <robin@icewind.nl>
 *
 * @license GNU AGPL version 3 or any later version
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 */

namespace OCA\groupquota\tests\Quota;

use OCA\GroupQuota\AuditLog\Operation;
use OCA\GroupQuota\Quota\QuotaManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\FileInfo;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Test\TestCase;

class QuotaManagerTest extends TestCase {
	private function getConfig($quotas): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')
			->willReturnCallback(function ($app, $key) use ($quotas) {
				$group = substr($key, strlen('quota_'));
				return isset($quotas[$group]) ? $quotas[$group] : FileInfo::SPACE_UNLIMITED;
			});
		return $config;
	}

	private function getGroupManager($groups): IGroupManager {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')
			->willReturnCallback(function (IUser $user) use ($groups) {
				return isset($groups[$user->getUID()]) ? $groups[$user->getUID()] : [];
			});
		return $groupManager;
	}

	private function getUser(string $userId): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')
			->willReturn($userId);
		return $user;
	}

	public function testGetUserQuota() {
		$config = $this->getConfig([
			'foo' => 1024,
		]);
		$groupManager = $this->getGroupManager([
			'bar' => ['asd', 'foo'],
		]);

		$quotaManager = new QuotaManager($config, $groupManager, $this->createMock(IEventDispatcher::class));

		$this->assertEquals(1024, $quotaManager->getGroupQuota('foo'));
		$this->assertEquals(FileInfo::SPACE_UNLIMITED, $quotaManager->getGroupQuota('asd'));

		$this->assertEquals(['foo', 1024], $quotaManager->getUserQuota($this->getUser('bar')));
	}

	public function testGetUserQuotaNone() {
		$config = $this->getConfig([
			'foo' => 1024,
		]);
		$groupManager = $this->getGroupManager([
			'bar' => ['asd'],
		]);

		$quotaManager = new QuotaManager($config, $groupManager, $this->createMock(IEventDispatcher::class));

		$this->assertEquals(['', FileInfo::SPACE_UNLIMITED], $quotaManager->getUserQuota($this->getUser('bar')));
	}

	/**
	 * @return \ArrayObject<int, CriticalActionPerformedEvent>
	 */
	private function captureEvents(IEventDispatcher $eventDispatcher): \ArrayObject {
		$events = new \ArrayObject();
		$eventDispatcher->method('dispatchTyped')
			->willReturnCallback(function (CriticalActionPerformedEvent $event) use ($events): void {
				$events[] = $event;
			});
		return $events;
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}

	public function testSetGroupQuotaLogsAuditEvent(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())
			->method('setAppValue')
			->with('groupquota', 'quota_foo', '1024');
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$events = $this->captureEvents($eventDispatcher);

		(new QuotaManager($config, $this->getGroupManager([]), $eventDispatcher))->setGroupQuota('foo', 1024);

		$this->assertCount(1, $events);
		$this->assertSame('Quota of group %s was set to %s bytes', $events[0]->getLogMessage());
		$this->assertSame(['groupId' => 'foo', 'quota' => 1024], $events[0]->getParameters());
		$this->assertOperation(Operation::GroupQuotaUpdated, $events[0]);
	}

	public function testDeleteGroupQuotaLogsAuditEvent(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())
			->method('deleteAppValue')
			->with('groupquota', 'quota_foo');
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$events = $this->captureEvents($eventDispatcher);

		(new QuotaManager($config, $this->getGroupManager([]), $eventDispatcher))->deleteGroupQuota('foo');

		$this->assertCount(1, $events);
		$this->assertSame('Quota of group %s was deleted', $events[0]->getLogMessage());
		$this->assertSame(['groupId' => 'foo'], $events[0]->getParameters());
		$this->assertOperation(Operation::GroupQuotaDeleted, $events[0]);
	}
}

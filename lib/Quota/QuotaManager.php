<?php

/**
 * @copyright Copyright (c) 2018 Robin Appelman <robin@icewind.nl>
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

namespace OCA\GroupQuota\Quota;

use OCA\GroupQuota\AuditLog\Operation;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\FileInfo;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;

class QuotaManager {
	public function __construct(
		private readonly IConfig $config,
		private readonly IGroupManager $groupManager,
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}

	public function getGroupQuota(string $groupId): int {
		return (int)$this->config->getAppValue('groupquota', 'quota_' . $groupId, (string)FileInfo::SPACE_UNLIMITED);
	}

	public function getUserQuota(IUser $user) {
		$groupIds = $this->groupManager->getUserGroupIds($user);
		foreach ($groupIds as $groupId) {
			$quota = $this->getGroupQuota($groupId);
			if ($quota >= 0) {
				return [$groupId, $quota];
			}
		}
		return ['', FileInfo::SPACE_UNLIMITED];
	}

	public function setGroupQuota(string $groupId, int $quota) {
		$this->config->setAppValue('groupquota', 'quota_' . $groupId, (string)$quota);
		$this->eventDispatcher->dispatchTyped(Operation::GroupQuotaUpdated->event('Quota of group %s was set to %s bytes', [
			'groupId' => $groupId,
			'quota' => $quota,
		]));
	}

	public function getQuotaList() {
		$appKeys = $this->config->getAppKeys('groupquota');
		$quotas = [];
		foreach ($appKeys as $appKey => $appKeyValue) {
			$appKeyValueArray = explode('_', $appKeyValue, 2);

			if (sizeof($appKeyValueArray) != 2) {
				continue;
			}
			if ($appKeyValueArray[0] != 'quota') {
				continue;
			}

			$groupId = $appKeyValueArray[1];
			$quota = $this->config->getAppValue('groupquota', $appKeyValue);

			$quotas[$groupId] = $quota;
		}
		return $quotas;
	}

	public function deleteGroupQuota(string $groupId) {
		$this->config->deleteAppValue('groupquota', 'quota_' . $groupId);
		$this->eventDispatcher->dispatchTyped(Operation::GroupQuotaDeleted->event('Quota of group %s was deleted', [
			'groupId' => $groupId,
		]));
	}
}

<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\groupquota\tests\AuditLog;

use OCA\GroupQuota\AuditLog\Operation;
use Test\TestCase;

class OperationTest extends TestCase {
	public function testOperationIdsMatchFormat(): void {
		foreach (Operation::cases() as $operation) {
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
		}
	}

	public function testEventCarriesMessageParametersAndOperation(): void {
		$event = Operation::GroupQuotaUpdated->event('Message %s %s', ['first' => 'a', 'second' => 2]);

		$this->assertSame('Message %s %s', $event->getLogMessage());
		$this->assertSame(['first' => 'a', 'second' => 2], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		if (method_exists($event, 'getOperation')) {
			$this->assertSame(Operation::GroupQuotaUpdated->value, $event->getOperation());
		}
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::GroupQuotaUpdated->event('Message %s', ['value' => null]);

		$this->assertSame(['value' => ''], $event->getParameters());
	}
}

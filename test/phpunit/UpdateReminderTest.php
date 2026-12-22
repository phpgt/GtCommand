<?php
namespace GT\GtCommand\Test;

use GT\GtCommand\UpdateReminder;
use PHPUnit\Framework\TestCase;

class UpdateReminderTest extends TestCase {
	private const int DAY = 86400;

	public function testReminderBoundaries():void {
		$reminder = new UpdateReminder("/src/gt", "");
		$installed = 1000000;
		self::assertNull($reminder->message($installed, $installed + 30 * self::DAY - 1, true));
		foreach([30, 59] as $days) {
			$message = $reminder->message($installed, $installed + $days * self::DAY, true);
			self::assertStringStartsWith("Reminder:", $message);
			self::assertStringNotContainsString("composer", $message);
		}
		$now = $installed + 60 * self::DAY;
		self::assertStringStartsWith("\033[1;31mWarning", $reminder->message($installed, $now, true));
		self::assertStringStartsWith("Warning:", $reminder->message($installed, $now, false));
	}

	public function testGlobalComposer():void {
		$reminder = new UpdateReminder("/custom/vendor/phpgt/gtcommand", "/custom");
		self::assertStringEndsWith(
			"composer global update phpgt/gtcommand",
			$reminder->message(0, 30 * self::DAY, false),
		);
	}

	public function testDockerInstaller():void {
		$reminder = new UpdateReminder("/tmp/composer/vendor/phpgt/gtcommand", "/tmp/composer");
		$message = $reminder->message(0, 30 * self::DAY, false);
		self::assertStringContainsString('docker run --rm -v "${COMPOSER_HOME:-$HOME/.config/composer}:/tmp/composer"', $message);
		self::assertStringEndsWith("-e COMPOSER_HOME=/tmp/composer composer:2 composer global update phpgt/gtcommand", $message);
	}

	public function testProjectComposer():void {
		$reminder = new UpdateReminder("/project/vendor/phpgt/gtcommand", "/custom");
		self::assertStringEndsWith(
			"In /project run: composer update phpgt/gtcommand",
			$reminder->message(0, 30 * self::DAY, false),
		);
	}
}

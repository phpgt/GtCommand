<?php
namespace GT\GtCommand;

class UpdateReminder {
	private const int REMINDER_DAYS = 30;
	private const int WARNING_DAYS = 60;

	public function __construct(
		private string $packageDirectory,
		private string $composerHome,
	) {}

	public static function forCurrentInstall():?string {
		// Composer replaces the package on update. Archive modification times
		// can predate installation, so use the local inode change time instead.
		$package = dirname(__DIR__);
		$installedAt = filectime("$package/composer.json");
		if($installedAt === false) {
			return null;
		}

		$home = getenv("HOME");
		$config = getenv("XDG_CONFIG_HOME") ?: "$home/.config";
		$composerHome = getenv("COMPOSER_HOME")
			?: (is_dir("$home/.composer") ? "$home/.composer" : "$config/composer");
		$reminder = new self($package, realpath($composerHome) ?: "");
		$colour = !getenv("NO_COLOR") && getenv("TERM") !== "dumb";
		return $reminder->message($installedAt, time(), $colour);
	}

	public function message(int $installedAt, int $now, bool $colour):?string {
		$days = (int)floor(($now - $installedAt) / 86400);
		if($days < self::REMINDER_DAYS) {
			return null;
		}

		$label = "Reminder";
		if($days >= self::WARNING_DAYS) {
			$label = $colour ? "\033[1;31mWarning\033[0m" : "Warning";
		}

		return "$label: This copy of gt is about $days days old. Check for updates.\n"
			. $this->instructions();
	}

	private function instructions():string {
		$update = "update phpgt/gtcommand";
		if($this->composerHome !== ""
			&& "$this->composerHome/vendor/phpgt/gtcommand" === $this->packageDirectory
		) {
			if($this->composerHome === "/tmp/composer") {
				return 'For the PHP.GT Docker installer, run on the host:' . PHP_EOL
					. 'docker run --rm -v "${COMPOSER_HOME:-$HOME/.config/composer}:/tmp/composer"'
					. " -e COMPOSER_HOME=/tmp/composer composer:2 composer global $update";
			}

			return "Run: composer global $update";
		}

		if(str_ends_with($this->packageDirectory, "/vendor/phpgt/gtcommand")) {
			$root = dirname($this->packageDirectory, 3);
			return "In $root run: composer $update";
		}

		return "Use the same method you used to install gt to update it.";
	}
}

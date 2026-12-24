<?php
namespace GT\GtCommand\Command;

use GT\Cli\Argument\ArgumentValueList;
use GT\Daemon\Pool;
use GT\Daemon\Process;

class RunProcessFactory {
	public function createServeProcess(string $script, ArgumentValueList $arguments):Process {
		$serveArgs = [
			...($arguments->contains("debug") ? ["--debug"] : []),
			"--bind", $arguments->get("bind", "0.0.0.0"),
			"--port", $arguments->get("port", "8080"),
			"--threads", $arguments->get("threads", "8"),
		];

		return new Process($script, "serve", ...$serveArgs);
	}

	public function createProcessPool(string $script, ArgumentValueList $arguments, Process $serve):Pool {
		$pool = new Pool();
		$pool->add("serve", $serve);

		if(!$arguments->contains("no-build")) {
			$pool->add("build", new Process($script, "build", "--watch"));
		}

		if(!$arguments->contains("no-cron") && is_file("crontab")) {
			$pool->add("cron", new Process($script, "cron", "--watch"));
		}

		return $pool;
	}

	public function getLocalUrl(string $bindValue, string $portValue):string {
		$host = in_array($bindValue, ["0.0.0.0", "127.0.0.1"], true)
			? "localhost"
			: $bindValue;
		$port = $portValue === "80" ? "" : ":$portValue";

		/** @noinspection HttpUrlsUsage */
		return "http://$host$port";
	}
}

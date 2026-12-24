<?php
namespace GT\GtCommand\Command;

use GT\Cli\Argument\ArgumentValueList;
use GT\Cli\Command\Command;
use GT\Cli\Parameter\Parameter;
use GT\Cli\StreamName;
use GT\Daemon\Pool;
use GT\Daemon\Process;

class RunCommand extends Command {
	private RunProcessFactory $processFactory;

	public function __construct(?RunProcessFactory $processFactory = null) {
		$this->processFactory = $processFactory ?? new RunProcessFactory();
	}

	public function run(?ArgumentValueList $arguments = null):int {
		global $argv;

		$exitCode = 1;
		$projectError = $this->getProjectError();
		if($projectError !== null) {
			$this->writeLine($projectError, StreamName::ERROR);
		}
		else {
			$bindValue = $arguments->get("bind", "0.0.0.0");
			$portValue = $arguments->get("port", "8080");
			$serve = $this->createServeProcess($argv[0], $arguments);
			$pool = $this->createProcessPool($argv[0], $arguments, $serve);
			$pool->exec();

			if($this->reportServerStartup($serve, $this->getLocalUrl($bindValue, $portValue))) {
				$this->monitorProcesses($pool, $serve);
				$exitCode = 2;
			}
		}

		return $exitCode;
	}

	public function getName():string {
		return "run";
	}

	private function createServeProcess(string $script, ArgumentValueList $arguments):Process {
		return $this->processFactory->createServeProcess($script, $arguments);
	}

	private function createProcessPool(string $script, ArgumentValueList $arguments, Process $serve):Pool {
		return $this->processFactory->createProcessPool($script, $arguments, $serve);
	}

	private function getLocalUrl(string $bindValue, string $portValue):string {
		return $this->processFactory->getLocalUrl($bindValue, $portValue);
	}

	private function reportServerStartup(Process $serve, string $localUrl):bool {
		$this->write("Starting WebEngine...");
		usleep(500_000);
		$isRunning = $serve->isRunning();
		if($isRunning) {
			$this->writeLine(" ✅");
			usleep(500_000);
			$this->writeLine();
			$this->writeLine("To view your application in your"
				. " browser, visit: $localUrl");
			$this->writeLine("To stop running, press [CTRL]+[C].");
			$this->writeLine();
			usleep(500_000);
		}
		else {
			$this->writeLine(" ❌");
			$this->write($serve->getOutput(Process::PIPE_ERROR), StreamName::ERROR);
		}

		return $isRunning;
	}

	private function monitorProcesses(Pool $pool, Process $serve):void {
		$this->write($serve->getOutput());
		$this->write($serve->getOutput(Process::PIPE_ERROR), StreamName::ERROR);

		do {
			$this->write($pool->read());
			$this->write($pool->read(Process::PIPE_ERROR), StreamName::ERROR);
			usleep(100_000);
		}
		while($serve->isRunning());

		$this->writeLine("The server process has ended.");
	}

	private function getProjectError():?string {
		$currentDirectory = getcwd();
		if($currentDirectory === false) {
			return "Error: Could not determine the current directory";
		}

		$directory = $currentDirectory;
		while(true) {
			$installed = is_file("$directory/vendor/phpgt/webengine/go.php");
			if($installed || $this->requiresWebEngine($directory)) {
				if($directory === $currentDirectory) {
					return $installed ? null : "Error: WebEngine dependencies are missing."
						. " Run 'composer install', then retry 'gt run'.";
				}

				$instructions = $installed
					? "Run 'gt run' from that directory."
					: "Run 'composer install' there, then run 'gt run'.";
				return "Error: WebEngine project found at $directory. $instructions";
			}

			$parent = dirname($directory);
			if($parent === $directory) {
				return "Error: Current directory is not a WebEngine project";
			}
			$directory = $parent;
		}
	}

	private function requiresWebEngine(string $directory):bool {
		$manifest = "$directory/composer.json";
		if(!is_file($manifest) || !is_readable($manifest)) {
			return false;
		}

		$json = file_get_contents($manifest);
		if($json === false) {
			return false;
		}

		$composerConfig = json_decode($json, true);
		return isset($composerConfig["require"]["phpgt/webengine"]);
	}

	public function getDescription():string {
		return "Run all background scripts at once (serve, build, cron)";
	}

	public function getRequiredNamedParameterList():array {
		return [];
	}

	public function getOptionalNamedParameterList():array {
		return [];
	}

	public function getRequiredParameterList():array {
		return [];
	}

	public function getOptionalParameterList():array {
		return [
			new Parameter(
				true,
				"port",
				"p"
			),
			new Parameter(
				true,
				"bind",
				"b"
			),
			new Parameter(
				false,
				"debug",
				"d"
			),
			new Parameter(
				false,
				"no-build"
			),
			new Parameter(
				false,
				"no-cron"
			)
		];
	}
}

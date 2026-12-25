<?php
namespace GT\GtCommand\Test\Command;

use FilesystemIterator;
use GT\Cli\Stream;
use GT\Daemon\Pool;
use GT\Daemon\Process;
use GT\GtCommand\Command\RunCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

class RunCommandTest extends TestCase {
	#[DataProvider("projectErrors")]
	public function testProjectError(
		?string $manifest,
		bool $installed,
		bool $nested,
		string $error,
	):void {
		$projectRoot = sys_get_temp_dir() . "/phpgt-run-command-" . uniqid();
		mkdir($projectRoot);
		try {
			if($manifest !== null) {
				file_put_contents("$projectRoot/composer.json", $manifest);
			}
			if($installed) {
				mkdir("$projectRoot/vendor/phpgt/webengine", recursive: true);
				touch("$projectRoot/vendor/phpgt/webengine/go.php");
			}
			$directory = $projectRoot;
			if($nested) {
				$directory .= "/page/class";
				mkdir($directory, recursive: true);
				file_put_contents("$directory/composer.json", '{}');
			}

			$command = [PHP_BINARY, dirname(__DIR__, 3) . "/bin/gt", "run"];
			$process = proc_open($command, [
				1 => ["pipe", "w"],
				2 => ["pipe", "w"],
			], $pipes, $directory);
			self::assertIsResource($process);
			$stdout = stream_get_contents($pipes[1]);
			$stderr = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);

			self::assertSame(1, proc_close($process));
			self::assertSame("", $stdout);
			self::assertSame(sprintf($error, $projectRoot) . PHP_EOL, $stderr);
		}
		finally {
			$files = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($projectRoot, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST,
			);
			foreach($files as $file) {
				if($file->isDir()) {
					rmdir($file->getPathname());
				}
				else {
					unlink($file->getPathname());
				}
			}
			rmdir($projectRoot);
		}
	}

	public static function projectErrors():array {
		$webEngine = '{"require":{"phpgt/webengine":"^2.0"}}';
		return [
			"root without dependencies" => [
				$webEngine, false, false,
				"Error: WebEngine dependencies are missing. Run 'composer install', then retry 'gt run'.",
			],
			"nested with dependencies" => [
				null, true, true,
				"Error: WebEngine project found at %s. Run 'gt run' from that directory.",
			],
			"nested without dependencies" => [
				$webEngine, false, true,
				"Error: WebEngine project found at %s. Run 'composer install' there, then run 'gt run'.",
			],
			"unrelated Composer project" => [
				'{"require":{"phpgt/cli":"^2.0"}}', false, false,
				"Error: Current directory is not a WebEngine project",
			],
		];
	}
	#[DataProvider("localUrls")]
	public function testGetLocalUrl(string $bind, string $port, string $expected):void {
		$command = new RunCommand();
		$method = new ReflectionMethod($command, "getLocalUrl");

		self::assertSame($expected, $method->invoke($command, $bind, $port));
	}

	public static function localUrls():array {
		return [
			"default 0.0.0.0 and 8080" => ["0.0.0.0", "8080", "http://localhost:8080"],
			"loopback 127.0.0.1 and port 80" => ["127.0.0.1", "80", "http://localhost"],
			"custom host and port" => ["192.168.1.10", "9000", "http://192.168.1.10:9000"],
		];
	}

	public function testReportServerStartupSuccess():void {
		$serve = $this->createMock(Process::class);
		$serve->expects(self::once())
			->method("isRunning")
			->willReturn(true);

		$result = null;
		[$stdout, $stderr] = $this->captureOutput(function(RunCommand $command) use (&$result, $serve):void {
			$method = new ReflectionMethod($command, "reportServerStartup");
			$result = $method->invoke($command, $serve, "http://localhost:8080");
		});

		self::assertTrue($result);
		self::assertStringContainsString("Starting WebEngine...", $stdout);
		self::assertStringContainsString("✅", $stdout);
		self::assertStringContainsString("http://localhost:8080", $stdout);
		self::assertStringContainsString("To stop running, press [CTRL]+[C].", $stdout);
		self::assertSame("", $stderr);
	}

	public function testReportServerStartupFailure():void {
		$serve = $this->createMock(Process::class);
		$serve->expects(self::once())
			->method("isRunning")
			->willReturn(false);
		$serve->expects(self::once())
			->method("getOutput")
			->with(Process::PIPE_ERROR)
			->willReturn("bind failed");

		$result = null;
		[$stdout, $stderr] = $this->captureOutput(function(RunCommand $command) use (&$result, $serve):void {
			$method = new ReflectionMethod($command, "reportServerStartup");
			$result = $method->invoke($command, $serve, "http://localhost:8080");
		});

		self::assertFalse($result);
		self::assertStringContainsString("Starting WebEngine...", $stdout);
		self::assertStringContainsString("❌", $stdout);
		self::assertStringContainsString("bind failed", $stderr);
	}

	public function testMonitorProcessesStopsWhenServeEnds():void {
		$serve = $this->createMock(Process::class);
		$serve->expects(self::exactly(2))
			->method("getOutput")
			->willReturnMap([
				[Process::PIPE_OUT, "initial out"],
				[Process::PIPE_ERROR, "initial err"],
			]);
		$serve->expects(self::exactly(2))
			->method("isRunning")
			->willReturnOnConsecutiveCalls(true, false);

		$pool = $this->createMock(Pool::class);
		$pool->expects(self::exactly(4))
			->method("read")
			->willReturnMap([
				[Process::PIPE_OUT, "pool out"],
				[Process::PIPE_ERROR, "pool err"],
			]);

		[$stdout, $stderr] = $this->captureOutput(function(RunCommand $command) use ($pool, $serve):void {
			$method = new ReflectionMethod($command, "monitorProcesses");
			$method->invoke($command, $pool, $serve);
		});

		self::assertStringContainsString("initial out", $stdout);
		self::assertStringContainsString("pool out", $stdout);
		self::assertStringContainsString("The server process has ended.", $stdout);
		self::assertStringContainsString("initial err", $stderr);
		self::assertStringContainsString("pool err", $stderr);
	}

	/** @return array{string, string} */
	private function captureOutput(callable $callback):array {
		$inFile = tempnam(sys_get_temp_dir(), "phpgt-run-in-");
		$outFile = tempnam(sys_get_temp_dir(), "phpgt-run-out-");
		$errFile = tempnam(sys_get_temp_dir(), "phpgt-run-err-");
		self::assertIsString($inFile);
		self::assertIsString($outFile);
		self::assertIsString($errFile);

		$command = new RunCommand();
		$stream = new Stream($inFile, $outFile, $errFile);
		$command->setStream($stream);

		try {
			$callback($command);
			$stream->getOutStream()->fflush();
			$stream->getErrorStream()->fflush();
			$command->setStream(null);
			unset($stream);
			return [
				(string)file_get_contents($outFile),
				(string)file_get_contents($errFile),
			];
		}
		finally {
			$command->setStream(null);
			unset($stream);
			foreach([$inFile, $outFile, $errFile] as $file) {
				if(is_file($file)) {
					unlink($file);
				}
			}
		}
	}
}

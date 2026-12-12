<?php
namespace GT\GtCommand\Blueprint;

use GT\Daemon\Process;
use SplFileObject;

class Blueprint {
	public function __construct(
		private string $key,
		private string $title,
		private string $description,
		private string $branch = "master",
	) {
	}

	public function getKey():string {
		return $this->key;
	}

	public function getTitle():string {
		return $this->title;
	}

	public function getDescription():string {
		return $this->description;
	}

	public function createProject(string $dir):Process {
		return new Process(
			"composer",
			"create-project",
			"--remove-vcs",
			"webengine-blueprints/" . $this->key . ":dev-" . $this->branch,
			$dir
		);
	}

	public function updateDependencies(string $dir):Process {
		$process = new Process(
			"composer",
			"update",
		);
		$process->setExecCwd($dir);
		return $process;
	}

}

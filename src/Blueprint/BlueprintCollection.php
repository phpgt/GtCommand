<?php
namespace GT\GtCommand\Blueprint;

use Countable;
use Iterator;
use RuntimeException;

/** @implements Iterator<int, Blueprint> */
class BlueprintCollection implements Iterator, Countable {
	private const REPOSITORIES = "https://api.github.com/orgs/WebEngineBlueprints/repos";

	/** @var array<int, Blueprint> */
	private array $blueprintArray;
	private int $iteratorKey = 0;

	/** @param null|callable(string):(string|false) $fetch */
	public function __construct(?callable $fetch = null) {
		$fetch ??= self::fetch(...);
		$blueprints = [];
		$page = 1;
		do {
			$json = $fetch(self::REPOSITORIES . "?per_page=100&page=$page");
			if($json === false) {
				throw new RuntimeException(
					"Could not reach GitHub. Creating a project requires an internet connection."
				);
			}
			$repositories = json_decode($json);
			if(!is_array($repositories)) {
				throw new RuntimeException("GitHub could not supply the blueprint list. Please try again later.");
			}
			foreach($repositories as $repository) {
				$blueprint = $this->parseRepository($repository);
				if($blueprint) {
					$blueprints[$blueprint->getKey()] = $blueprint;
				}
			}
			$hasNextPage = count($repositories) === 100;
			$page++;
		}
		while($hasNextPage);

		if(!$blueprints) {
			throw new RuntimeException("No blueprints are available on GitHub.");
		}
		ksort($blueprints);
		// Keep the empty project as the default choice.
		if(isset($blueprints["empty"])) {
			$blueprints = ["empty" => $blueprints["empty"]] + $blueprints;
		}
		$this->blueprintArray = array_values($blueprints);
	}

	private static function fetch(string $url):string|false {
		$context = stream_context_create(["http" => [
			"user_agent" => "PHP.GT GtCommand",
			"timeout" => 10,
			"ignore_errors" => true,
		]]);
		// Connection failures are reported by the command.
		set_error_handler(static fn():bool => true, E_WARNING);
		try {
			return file_get_contents($url, false, $context);
		}
		finally {
			restore_error_handler();
		}
	}

	private function parseRepository(mixed $repository):?Blueprint {
		$key = strtolower($repository->name ?? "");
		if(!preg_match('/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/D', $key)
		|| ($repository->archived ?? false) || ($repository->disabled ?? false)) {
			return null;
		}
		return new Blueprint(
			$key,
			ucwords(str_replace(["-", "_"], " ", $key)),
			$repository->description ?? "",
			$repository->default_branch ?? "master",
		);
	}

	public function rewind():void {
		$this->iteratorKey = 0;
	}

	public function key():int {
		return $this->iteratorKey;
	}

	public function valid():bool {
		return isset($this->blueprintArray[$this->key()]);
	}

	public function current():Blueprint {
		return $this->blueprintArray[$this->key()];
	}

	public function next():void {
		$this->iteratorKey++;
	}

	public function count():int {
		return count($this->blueprintArray);
	}

	public function getByIndex(int $index):?Blueprint {
		return $this->blueprintArray[$index] ?? null;
	}

	public function getByKey(string $key):?Blueprint {
		foreach($this as $blueprint) {
			if(strcasecmp($blueprint->getKey(), $key) === 0) {
				return $blueprint;
			}
		}

		return null;
	}
}

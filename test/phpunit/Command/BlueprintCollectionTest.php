<?php
namespace GT\GtCommand\Test\Command;

use GT\GtCommand\Blueprint\BlueprintCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BlueprintCollectionTest extends TestCase {
	public function testOrganisationRepositories():void {
		$collection = new BlueprintCollection(function(string $url):string {
			self::assertSame("https://api.github.com/orgs/WebEngineBlueprints/repos?per_page=100&page=1", $url);
			return json_encode([
				["name" => "zoo-map", "description" => "A map", "default_branch" => "main"],
				["name" => ".github"],
				["name" => "old", "archived" => true],
				["name" => "empty", "description" => null],
				["name" => "atlas"],
			]);
		});
		self::assertCount(3, $collection);
		self::assertSame("empty", $collection->getByIndex(0)->getKey());
		self::assertSame("atlas", $collection->getByIndex(1)->getKey());
		$map = $collection->getByKey("ZOO-MAP");
		self::assertSame("Zoo Map", $map->getTitle());
		self::assertSame("A map", $map->getDescription());
		self::assertContains("webengine-blueprints/zoo-map:dev-main", $map->createProject("app")->getCommand());
	}

	public function testPagination():void {
		$collection = new BlueprintCollection(function(string $url):string {
			if(str_ends_with($url, "&page=1")) {
				return json_encode(array_map(fn($i) => ["name" => "app-$i"], range(1, 100)));
			}
			self::assertStringEndsWith("&page=2", $url);
			return '[{"name":"more"}]';
		});
		self::assertCount(101, $collection);
		self::assertNotNull($collection->getByKey("more"));
	}

	#[DataProvider("failures")]
	public function testUnavailable(string|false $response, string $reason):void {
		self::expectException(RuntimeException::class);
		self::expectExceptionMessage($reason);
		new BlueprintCollection(fn() => $response);
	}

	public static function failures():array {
		return [
			[false, "internet connection"],
			["invalid", "GitHub"],
			['{"message":"API rate limit exceeded"}', "GitHub"],
			["[]", "No blueprints"],
		];
	}
}

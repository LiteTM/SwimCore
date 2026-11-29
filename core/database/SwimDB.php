<?php

namespace core\database;

use core\SwimCore;
use core\utils\TimeHelper;
use pocketmine\scheduler\ClosureTask;
use Throwable;

// Flat-file JSON store replacing MySQL: one file per table, rows keyed by xuid, held in memory, flushed every minute and on disable.
// shortcut: whole tables live in memory and are rewritten on flush, move to per-player files if player count gets into the tens of thousands.
final class SwimDB
{

  private static string $dir = "";
  /** @var array<string, array<string, array>> */
  private static array $tables = [];
  /** @var array<string, true> */
  private static array $dirty = [];

  public static function initialize(SwimCore $core): void
  {
    self::$dir = $core->getDataFolder() . "db" . DIRECTORY_SEPARATOR;
    @mkdir(self::$dir, 0777, true);
    $core->getScheduler()->scheduleRepeatingTask(new ClosureTask(fn() => self::flush()), TimeHelper::minutesToTicks(1));
  }

  public static function get(string $table, string $key): ?array
  {
    return self::table($table)[$key] ?? null;
  }

  // merges $fields into the row (creates it if missing), like INSERT ... ON DUPLICATE KEY UPDATE
  public static function upsert(string $table, string $key, array $fields): void
  {
    self::table($table);
    self::$tables[$table][$key] = $fields + (self::$tables[$table][$key] ?? []);
    self::$dirty[$table] = true;
  }

  public static function delete(string $table, string $key): void
  {
    self::table($table);
    unset(self::$tables[$table][$key]);
    self::$dirty[$table] = true;
  }

  /** @return array<string, array> */
  public static function all(string $table): array
  {
    return self::table($table);
  }

  // finds the first row whose "name" matches case-insensitively, returns [key, row] or null
  public static function findByName(string $table, string $name): ?array
  {
    foreach (self::table($table) as $key => $row) {
      if (strcasecmp((string)($row["name"] ?? ""), $name) === 0) return [(string)$key, $row];
    }
    return null;
  }

  public static function flush(): void
  {
    foreach (self::$dirty as $table => $_) {
      try {
        $file = self::$dir . $table . ".json";
        $tmp = $file . ".tmp";
        // write then rename so a crash mid-write never corrupts the real file
        if (file_put_contents($tmp, json_encode(self::$tables[$table], JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE)) !== false) {
          @rename($tmp, $file);
          unset(self::$dirty[$table]);
        }
      } catch (Throwable $e) {
        \GlobalLogger::get()->logException($e);
      }
    }
  }

  public static function close(): void
  {
    self::flush();
  }

  private static function &table(string $table): array
  {
    if (!isset(self::$tables[$table])) {
      $data = [];
      $file = self::$dir . $table . ".json";
      if (is_file($file)) {
        $decoded = json_decode((string)@file_get_contents($file), true);
        if (is_array($decoded)) {
          $data = $decoded;
        } else {
          @rename($file, $file . ".corrupt-" . time()); // keep the bad file instead of crashing or overwriting it
        }
      }
      self::$tables[$table] = $data;
    }
    return self::$tables[$table];
  }

}

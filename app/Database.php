<?php
declare(strict_types=1);
namespace Concourse;

use Concourse\Support\HttpError;
use Concourse\Support\Input;
use PDO;

/** PDO wrapper: prefix substitution is restricted to schema-defined table identifiers. */
final class Database
{
    public readonly PDO $pdo;
    public readonly string $driver;
    public readonly string $prefix;
    public function __construct(array $config)
    {
        $this->driver = $config['driver'] ?? 'mysql';
        $this->prefix = $config['prefix'] ?? 'cc_';
        HttpError::check(preg_match('/^[a-z][a-z0-9_]{0,19}$/D', $this->prefix) === 1, 400, 'Table prefix must start with a lowercase letter and contain up to 20 letters, digits or underscores.');
        HttpError::check(in_array($this->driver, ['mysql', 'sqlite'], true), 400, 'Choose MySQL/MariaDB or SQLite.');
        if ($this->driver === 'sqlite') {
            $path = $config['path'] ?? ROOT . '/storage/community.sqlite';
            $this->pdo = new PDO('sqlite:' . $path);
            $this->pdo->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
        } else {
            $host = $config['host'] ?? '127.0.0.1';
            $name = $config['name'] ?? '';
            HttpError::check(preg_match('/^[a-zA-Z0-9_.-]+$/D', $host) === 1 && preg_match('/^[a-zA-Z0-9_-]+$/D', $name) === 1, 400, 'Invalid database host or name.');
            $port = Input::id($config['port'] ?? 3306, 'database port', 1, 65535);
            $this->pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $config['username'] ?? '', $config['password'] ?? '', [PDO::ATTR_TIMEOUT => 8]);
        }
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }
    public function sql(string $sql): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', function (array $match): string {
            if (!isset(Schema::tables()[$match[1]])) throw new \LogicException('Unknown table.');
            return '`' . $this->prefix . $match[1] . '`';
        }, $sql);
    }
    public function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($this->sql($sql));
        foreach (array_values($params) as $index => $value) {
            $type = is_int($value) || is_bool($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $statement->bindValue($index + 1, is_bool($value) ? (int)$value : $value, $type);
        }
        $statement->execute();
        return $statement;
    }
    public function all(string $sql, array $params = []): array { return $this->run($sql, $params)->fetchAll(); }
    public function one(string $sql, array $params = []): ?array { $row = $this->run($sql, $params)->fetch(); return $row === false ? null : $row; }
    public function scalar(string $sql, array $params = []): mixed { return $this->run($sql, $params)->fetchColumn(); }
    public function insert(string $table, array $data): int
    {
        if($table==='users'&&isset($data['username']))$data['username_key']=mb_strtolower($data['username']);
        $definition = Schema::tables()[$table] ?? throw new \LogicException('Unknown table.');
        if (str_contains($definition, 'created_at ') && !isset($data['created_at'])) $data['created_at'] = Input::now();
        if (str_contains($definition, 'updated_at ') && !isset($data['updated_at'])) $data['updated_at'] = Input::now();
        foreach (array_keys($data) as $key) if (!preg_match('/^[a-z_][a-z0-9_]*$/D', $key)) throw new \LogicException('Invalid column.');
        $columns = implode(',', array_map(static fn(string $s): string => "`$s`", array_keys($data)));
        $marks = implode(',', array_fill(0, count($data), '?'));
        $this->run("INSERT INTO {{$table}} ($columns) VALUES ($marks)", array_values($data));
        return (int)$this->pdo->lastInsertId();
    }
    public function update(string $table, array $data, string $where, array $params): void
    {
        if($table==='users'&&isset($data['username']))$data['username_key']=mb_strtolower($data['username']);
        foreach (array_keys($data) as $key) if (!preg_match('/^[a-z_][a-z0-9_]*$/D', $key)) throw new \LogicException('Invalid column.');
        $set = implode(',', array_map(static fn(string $s): string => "`$s`=?", array_keys($data)));
        $this->run("UPDATE {{$table}} SET $set WHERE $where", [...array_values($data), ...$params]);
    }
    public function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try { $value = $callback(); $this->pdo->commit(); return $value; }
        catch (\Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
    }
    public function upsert(string $table, array $data, array $keys): void
    {
        $definition=Schema::tables()[$table]??throw new \LogicException('Unknown table.');
        if(str_contains($definition,'created_at ')&&!isset($data['created_at']))$data['created_at']=Input::now();
        if(str_contains($definition,'updated_at ')&&!isset($data['updated_at']))$data['updated_at']=Input::now();
        foreach([...array_keys($data),...$keys]as$key)if(!preg_match('/^[a-z_][a-z0-9_]*$/D',$key))throw new \LogicException('Invalid column.');
        $columns=implode(',',array_map(static fn(string $key):string=>"`$key`",array_keys($data)));$marks=implode(',',array_fill(0,count($data),'?'));$updates=array_diff(array_keys($data),$keys,['created_at']);
        if($this->driver==='mysql'){$set=$updates?implode(',',array_map(static fn(string $key):string=>"`$key`=VALUES(`$key`)",$updates)):'`'.$keys[0].'`=`'.$keys[0].'`';$suffix=' ON DUPLICATE KEY UPDATE '.$set;}
        else{$set=implode(',',array_map(static fn(string $key):string=>"`$key`=excluded.`$key`",$updates));$suffix=' ON CONFLICT ('.implode(',',array_map(static fn(string $key):string=>"`$key`",$keys)).') '.($updates?'DO UPDATE SET '.$set:'DO NOTHING');}
        $this->run("INSERT INTO {{$table}} ($columns) VALUES ($marks)".$suffix,array_values($data));
    }
    public function listMarks(array $ids): string { return implode(',', array_fill(0, count($ids), '?')); }
}

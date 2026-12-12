<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

$host = 'sql210.infinityfree.com';
$username = 'if0_43617632';
$password = 'JdzhjTSEzpcYe';
$dbname = 'if0_43617632_cwcms_db';

final class MysqliStatement
{
    public const FETCH_COLUMN = 1;

    private ?mysqli_stmt $statement;
    private ?mysqli_result $result = null;
    private int $affectedRows = 0;

    private function __construct(?mysqli_stmt $statement = null, ?mysqli_result $result = null, int $affectedRows = 0)
    {
        $this->statement = $statement;
        $this->result = $result;
        $this->affectedRows = $affectedRows;
    }

    public static function fromStatement(mysqli_stmt $statement): self
    {
        return new self($statement);
    }

    public static function fromResult(mysqli_result $result): self
    {
        return new self(null, $result, $result->num_rows);
    }

    public static function fromExecution(int $affectedRows): self
    {
        return new self(null, null, $affectedRows);
    }

    public function execute(array $parameters = []): bool
    {
        if ($this->statement === null) {
            throw new LogicException('Only prepared statements can be executed.');
        }

        if (count($parameters) !== $this->statement->param_count) {
            throw new InvalidArgumentException('The number of query parameters does not match the statement.');
        }

        if ($parameters !== []) {
            $values = array_values($parameters);
            $types = '';
            foreach ($values as $value) {
                if (is_int($value) || is_bool($value)) {
                    $types .= 'i';
                } elseif (is_float($value)) {
                    $types .= 'd';
                } else {
                    $types .= 's';
                }
            }

            $bindings = [$types];
            foreach ($values as $index => &$value) {
                $bindings[] = &$value;
            }
            unset($value);
            call_user_func_array([$this->statement, 'bind_param'], $bindings);
        }

        $this->statement->execute();
        $this->result = $this->statement->field_count > 0
            ? $this->statement->get_result()
            : null;
        $this->affectedRows = $this->result instanceof mysqli_result
            ? $this->result->num_rows
            : $this->statement->affected_rows;

        return true;
    }

    public function fetch(): array|false
    {
        if (!$this->result instanceof mysqli_result) {
            return false;
        }

        $row = $this->result->fetch_assoc();
        return $row === null ? false : $row;
    }

    public function fetchAll(?int $mode = null): array
    {
        if (!$this->result instanceof mysqli_result) {
            return [];
        }

        if ($mode === self::FETCH_COLUMN) {
            $values = [];
            while (($row = $this->result->fetch_row()) !== null) {
                $values[] = $row[0] ?? null;
            }

            return $values;
        }

        return $this->result->fetch_all(MYSQLI_ASSOC);
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (!$this->result instanceof mysqli_result) {
            return false;
        }

        $row = $this->result->fetch_row();
        return $row === null ? false : ($row[$column] ?? false);
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }
}

final class MysqliDatabase
{
    private mysqli $connection;
    private bool $transactionActive = false;

    public function __construct(mysqli $connection)
    {
        $this->connection = $connection;
    }

    public function prepare(string $sql): MysqliStatement
    {
        return MysqliStatement::fromStatement($this->connection->prepare($sql));
    }

    public function query(string $sql): MysqliStatement
    {
        $result = $this->connection->query($sql);
        return $result instanceof mysqli_result
            ? MysqliStatement::fromResult($result)
            : MysqliStatement::fromExecution($this->connection->affected_rows);
    }

    public function exec(string $sql): int
    {
        $this->connection->query($sql);
        return $this->connection->affected_rows;
    }

    public function beginTransaction(): bool
    {
        $result = $this->connection->begin_transaction();
        $this->transactionActive = $result;
        return $result;
    }

    public function commit(): bool
    {
        $result = $this->connection->commit();
        $this->transactionActive = false;
        return $result;
    }

    public function rollBack(): bool
    {
        $result = $this->connection->rollback();
        $this->transactionActive = false;
        return $result;
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }

    public function lastInsertId(): string
    {
        return (string) $this->connection->insert_id;
    }
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_connect($host, $username, $password, $dbname);
    if (!$conn) {
        throw new mysqli_sql_exception(mysqli_connect_error());
    }

    mysqli_set_charset($conn, 'utf8mb4');
    $conn->query("SET time_zone = '+08:00'");
    $db = new MysqliDatabase($conn);
} catch (mysqli_sql_exception $error) {
    error_log('Database connection failed: ' . $error->getMessage());
    http_response_code(500);
    exit('Database connection failed. Please try again later.');
}

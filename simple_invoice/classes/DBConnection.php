<?php
if(!defined('CF_ACCOUNT_ID')){
    require_once(__DIR__ . '/../initialize.php');
}
if(!defined('MYSQLI_ASSOC')) define('MYSQLI_ASSOC', 1);
if(!defined('MYSQLI_NUM')) define('MYSQLI_NUM', 2);
if(!defined('MYSQLI_BOTH')) define('MYSQLI_BOTH', 3);

class D1Result {
    private $rows = [];
    private $index = 0;
    public $num_rows = 0;

    public function __construct($rows = []) {
        $this->rows = is_array($rows) ? array_values($rows) : [];
        $this->num_rows = count($this->rows);
        $this->index = 0;
    }

    public function fetch_assoc() {
        if ($this->index >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->index++];
    }

    public function fetch_array($mode = MYSQLI_BOTH) {
        $row = $this->fetch_assoc();
        if ($row === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $row;
        }
        $num = array_values($row);
        if ($mode === MYSQLI_NUM) {
            return $num;
        }
        return array_merge($num, $row);
    }

    public function fetch_all($mode = MYSQLI_NUM) {
        if ($mode === MYSQLI_ASSOC) {
            return $this->rows;
        }
        $out = [];
        foreach ($this->rows as $row) {
            $num = array_values($row);
            $out[] = ($mode === MYSQLI_BOTH) ? array_merge($num, $row) : $num;
        }
        return $out;
    }

    public function data_seek($offset = 0) {
        $offset = (int)$offset;
        if ($offset >= 0 && $offset <= $this->num_rows) {
            $this->index = $offset;
            return true;
        }
        return false;
    }
}

class DBConnection {
    private $accountId;
    private $databaseId;
    private $apiToken;

    public $conn;
    public $error = '';
    public $insert_id = 0;
    public $affected_rows = 0;

    public function __construct() {
        $this->accountId  = defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : '';
        $this->databaseId = defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : '';
        $this->apiToken   = defined('CF_API_TOKEN') ? CF_API_TOKEN : '';

        if (!isset($this->conn)) {
            if (empty($this->accountId) || empty($this->databaseId) || empty($this->apiToken)) {
                echo 'Cannot connect to Cloudflare D1: missing credentials';
                exit;
            }
            $this->conn = $this;
        }
    }

    public function __destruct() {
        // No persistent socket to close for HTTP REST API
    }

    public function close() {
        return true;
    }

    public function real_escape_string($str) {
        return str_replace("'", "''", (string)$str);
    }

    /**
     * Translate MySQL-specific "INSERT INTO table SET col=val, ..." syntax
     * into standard SQL "INSERT INTO table (col, ...) VALUES (val, ...)" for SQLite/D1.
     */
    private function translateSql($sql) {
        $trimmed = ltrim($sql);
        if (preg_match('/^INSERT\s+INTO\s+(`?[a-zA-Z0-9_]+`?)\s+SET\s+(.+)$/is', $trimmed, $m)) {
            $table = $m[1];
            $assignments = $this->splitAssignments($m[2]);
            $cols = [];
            $vals = [];
            foreach ($assignments as $pair) {
                $eqPos = strpos($pair, '=');
                if ($eqPos !== false) {
                    $col = trim(substr($pair, 0, $eqPos));
                    $val = trim(substr($pair, $eqPos + 1));
                    $cols[] = $col;
                    $vals[] = $val;
                }
            }
            if (!empty($cols)) {
                return "INSERT INTO {$table} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
            }
        }
        return $sql;
    }

    /**
     * Split comma-separated "col = 'val'" assignments while respecting single/double quotes.
     */
    private function splitAssignments($str) {
        $parts = [];
        $current = '';
        $len = strlen($str);
        $inSingle = false;
        $inDouble = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            if ($ch === "'" && !$inDouble) {
                if ($inSingle && $i + 1 < $len && $str[$i + 1] === "'") {
                    $current .= "''";
                    $i++;
                    continue;
                }
                if ($i > 0 && $str[$i - 1] === '\\') {
                    // Replace MySQL \' with SQLite ''
                    $current = substr($current, 0, -1) . "''";
                    continue;
                }
                $inSingle = !$inSingle;
                $current .= $ch;
            } elseif ($ch === '"' && !$inSingle) {
                if ($i > 0 && $str[$i - 1] === '\\') {
                    $current .= $ch;
                    continue;
                }
                $inDouble = !$inDouble;
                $current .= $ch;
            } elseif ($ch === ',' && !$inSingle && !$inDouble) {
                $parts[] = trim($current);
                $current = '';
            } else {
                $current .= $ch;
            }
        }
        if (trim($current) !== '') {
            $parts[] = trim($current);
        }
        return $parts;
    }

    public function query($sql, $params = []) {
        $this->error = '';
        $sql = $this->translateSql($sql);

        $url = "https://api.cloudflare.com/client/v4/accounts/{$this->accountId}/d1/database/{$this->databaseId}/query";
        $payload = ['sql' => $sql];
        if (!empty($params)) {
            $payload['params'] = array_values($params);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer {$this->apiToken}",
                "Content-Type: application/json",
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || !empty($curlErr)) {
            $this->error = "D1 request failed: {$curlErr}";
            return false;
        }

        $data = json_decode($raw, true);
        if ($httpCode >= 400 || empty($data['success'])) {
            $errMsg = 'Unknown D1 error';
            if (!empty($data['errors'][0]['message'])) {
                $errMsg = $data['errors'][0]['message'];
            }
            $this->error = $errMsg;
            return false;
        }

        $first = $data['result'][0] ?? [];
        if (empty($first['success'])) {
            $this->error = $first['error'] ?? 'D1 query execution failed';
            return false;
        }

        $meta = $first['meta'] ?? [];
        $this->insert_id = isset($meta['last_row_id']) ? (int)$meta['last_row_id'] : 0;
        $this->affected_rows = isset($meta['changes']) ? (int)$meta['changes'] : 0;

        $isRead = preg_match('/^\s*(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', $sql) === 1;
        if ($isRead) {
            return new D1Result($first['results'] ?? []);
        }

        return true;
    }
}
?>

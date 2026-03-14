<?php
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 1);
error_reporting(E_ALL);
set_time_limit(3600);
ini_set('max_execution_time', 3600);

define('DB_HOST', 'localhost');
define('DB_NAME', 'moex_data');
define('DB_USER', 'root');
define('DB_PASS', '');

$POPULAR_TICKERS = [
    'SBER' => 'Сбербанк',
    'GAZP' => 'Газпром',
    'LKOH' => 'Лукойл',
    'MGNT' => 'Магнит',
    'ROSN' => 'Роснефть',
    'NVTK' => 'Новатэк',
    'TATN' => 'Татнефть',
    'CHMF' => 'Северсталь',
    'GMKN' => 'Норникель',
    'SNGS' => 'Сургутнефтегаз',
    'VTBR' => 'ВТБ',
    'MOEX' => 'Мосбиржа',
    'PLZL' => 'Полюс',
    'ALRS' => 'Алроса',
    'RTKM' => 'Ростелеком'
];

function getDb() {
    try {
        $conn = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        return $conn;
    } catch (PDOException $e) {
        error_log('DB Connection Error: ' . $e->getMessage());
        return null;
    }
}

function initDb() {
    try {
        $conn = new PDO('mysql:host=' . DB_HOST, DB_USER, DB_PASS);
        $conn->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->exec("USE " . DB_NAME);
        
        $sql = "CREATE TABLE IF NOT EXISTS stock_prices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticker VARCHAR(10) NOT NULL,
            company_name VARCHAR(100),
            trade_date DATE NOT NULL,
            open_price DECIMAL(10,2),
            high_price DECIMAL(10,2),
            low_price DECIMAL(10,2),
            close_price DECIMAL(10,2),
            avg_price DECIMAL(10,2),
            volume BIGINT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_ticker_date (ticker, trade_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $conn->exec($sql);
        
        $sql = "CREATE TABLE IF NOT EXISTS load_status (
            id INT AUTO_INCREMENT PRIMARY KEY,
            status VARCHAR(50) DEFAULT 'pending',
            started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            completed_at TIMESTAMP NULL,
            records_count INT DEFAULT 0,
            period INT DEFAULT 50
        )";
        $conn->exec($sql);
        
        return true;
    } catch (PDOException $e) {
        error_log('Init Database Error: ' . $e->getMessage());
        return false;
    }
}

function process() {
    $action = $_POST['action'] ?? $_GET['action'] ?? 'test';
    
    initDb();
    
    $conn = getDb();
    if (!$conn) {
        return ['success' => false, 'error' => 'Ошибка подключения к базе'];
    }
    
    try {
        switch ($action) {
            case 'check_data':
                return hasData($conn);
            case 'load_data':
                return load($conn);
            case 'load_data_with_period':
                return loadWithPeriod($conn);
            case 'clear_and_load':
                return clearAndLoad($conn);
            case 'clear_data':
                return clearData($conn);
            case 'check_load_status':
                return checkStatus($conn);
            case 'get_stats':
                return getStats($conn);
            case 'get_load_info':
                return getLoadInfo($conn);
            case 'get_companies':
                return getCompanies($conn);
            case 'test':
                return ['success' => true, 'message' => 'MOEX API работает', 'timestamp' => date('Y-m-d H:i:s')];
            case 'run_forecast':
                return runForecast();
            case 'min_risk_portfolio':
                return ['success' => false, 'message' => 'Функционал портфеля минимального риска в разработке'];
            case 'max_return_portfolio':
                return ['success' => false, 'message' => 'Функционал портфеля максимальной доходности в разработке'];
            default:
                return ['success' => false, 'error' => 'Неизвестное действие'];
        }
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Ошибка выполнения', 'message' => $e->getMessage()];
    }
}

function hasData($conn) {
    try {
        $stmt = $conn->query("SELECT COUNT(*) as count FROM stock_prices");
        $result = $stmt->fetch();
        $has_data = ($result && $result['count'] > 0);
        
        return ['success' => true, 'has_data' => $has_data];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Ошибка проверки данных', 'message' => $e->getMessage()];
    }
}

function load($conn) {
    try {
        $stmt = $conn->query("SELECT * FROM load_status WHERE status = 'pending' ORDER BY id DESC LIMIT 1");
        $pending = $stmt->fetch();
        
        if ($pending) {
            return ['success' => true, 'message' => 'Загрузка уже выполняется', 'already_running' => true];
        }
        
        $stmt = $conn->prepare("INSERT INTO load_status (status) VALUES ('pending')");
        $stmt->execute();
        
        $result = runPy();
        
        return ['success' => $result['success'], 'message' => $result['message'], 'output' => $result['output'] ?? []];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Ошибка запуска загрузки', 'message' => $e->getMessage()];
    }
}

function loadWithPeriod($conn) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $period = $input['period'] ?? 50;
        
        $stmt = $conn->query("SELECT * FROM load_status WHERE status = 'pending' ORDER BY id DESC LIMIT 1");
        $pending = $stmt->fetch();
        
        if ($pending) {
            return ['success' => true, 'message' => 'Загрузка уже выполняется', 'already_running' => true];
        }
        
        $conn->exec("TRUNCATE TABLE stock_prices");
        error_log("Таблица stock_prices очищена");
        
        $stmt = $conn->prepare("INSERT INTO load_status (status, records_count) VALUES ('pending', ?)");
        $stmt->execute([$period]);
        
        $result = runPyWithPeriod($period);
        
        return ['success' => $result['success'], 'message' => $result['message'], 'output' => $result['output'] ?? []];
        
    } catch (Exception $e) {
        error_log("Ошибка в loadWithPeriod: " . $e->getMessage());
        return ['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()];
    }
}

function runPyWithPeriod($period) {
    try {
        $python_script = __DIR__ . '/service.py';
        $python_exe = 'C:\\Users\\Almaz\\AppData\\Local\\Programs\\Python\\Python311\\python.exe';
        
        if (!file_exists($python_script)) {
            throw new Exception("Python скрипт не найден: $python_script");
        }
        
        if (!file_exists($python_exe)) {
            $python_exe = 'python';
        }
        
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $command = "chcp 65001 > NUL & start /B \"\" " . escapeshellarg($python_exe) . " " . escapeshellarg($python_script) . " " . escapeshellarg($period) . " > NUL 2>&1";
        } else {
            $command = "start /B \"\" " . escapeshellarg($python_exe) . " " . escapeshellarg($python_script) . " " . escapeshellarg($period) . " > /dev/null 2>&1 &";
        }
        
        pclose(popen($command, "r"));
        
        return ['success' => true, 'message' => "Загрузчик запущен (период: $period дней)", 'output' => ["Команда: $command"]];
        
    } catch (Exception $e) {
        error_log("Error in runPyWithPeriod: " . $e->getMessage());
        return ['success' => false, 'message' => 'Ошибка запуска Python: ' . $e->getMessage(), 'output' => []];
    }
}

function clearAndLoad($conn) {
    try {
        $stmt = $conn->query("SELECT * FROM load_status WHERE status = 'pending' ORDER BY id DESC LIMIT 1");
        $pending = $stmt->fetch();
        
        if ($pending) {
            return ['success' => false, 'message' => 'Загрузка уже выполняется', 'already_running' => true];
        }
        
        $conn->exec("TRUNCATE TABLE stock_prices");
        error_log("Таблица stock_prices очищена");
        
        $stmt = $conn->prepare("INSERT INTO load_status (status) VALUES ('pending')");
        $stmt->execute();
        
        $result = runPy();
        
        return ['success' => $result['success'], 'message' => 'Таблица очищена, ' . $result['message'], 'output' => $result['output'] ?? []];
        
    } catch (Exception $e) {
        error_log("Ошибка в clearAndLoad: " . $e->getMessage());
        return ['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()];
    }
}

function clearData($conn) {
    try {
        $conn->exec("TRUNCATE TABLE stock_prices");
        $conn->exec("UPDATE load_status SET status = 'error', completed_at = NOW() WHERE status = 'pending'");
        error_log("Таблица stock_prices очищена");
        
        return ['success' => true, 'message' => 'Данные успешно очищены'];
        
    } catch (Exception $e) {
        error_log("Ошибка в clearData: " . $e->getMessage());
        return ['success' => false, 'message' => 'Ошибка очистки: ' . $e->getMessage()];
    }
}

function runPy() {
    try {
        $python_script = __DIR__ . '/service.py';
        $python_exe = 'C:\\Users\\Almaz\\AppData\\Local\\Programs\\Python\\Python311\\python.exe';
        
        if (!file_exists($python_script)) {
            throw new Exception("Python скрипт не найден: $python_script");
        }
        
        if (!file_exists($python_exe)) {
            $python_exe = 'python';
        }
        
        $command = "start /B \"\" " . escapeshellarg($python_exe) . " " . escapeshellarg($python_script) . " > NUL 2>&1";
        pclose(popen($command, "r"));
        
        return ['success' => true, 'message' => 'Загрузчик запущен', 'output' => ["Команда: $command"]];
        
    } catch (Exception $e) {
        error_log("Error in runPy: " . $e->getMessage());
        return ['success' => false, 'message' => 'Ошибка запуска Python: ' . $e->getMessage(), 'output' => []];
    }
}

function checkStatus($conn) {
    try {
        $stmt = $conn->query("SELECT * FROM load_status ORDER BY id DESC LIMIT 1");
        $status = $stmt->fetch();
        
        $stmt = $conn->query("SELECT COUNT(*) as records FROM stock_prices");
        $records = $stmt->fetch();
        
        $stmt = $conn->query("SELECT COUNT(DISTINCT ticker) as tickers FROM stock_prices");
        $tickers = $stmt->fetch();
        
        $expected_tickers = 15;
        $is_completed = ($status && $status['status'] == 'completed') || ($tickers['tickers'] >= $expected_tickers);
        
        return ['success' => true, 'has_data' => ($records['records'] > 0), 'is_completed' => $is_completed, 'status' => $status['status'] ?? 'unknown', 'records' => (int)$records['records'], 'tickers' => (int)$tickers['tickers'], 'expected_tickers' => $expected_tickers];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Ошибка проверки статуса', 'message' => $e->getMessage()];
    }
}

function getLoadInfo($conn) {
    try {
        $stmt = $conn->query("SELECT * FROM load_status ORDER BY id DESC LIMIT 1");
        $status = $stmt->fetch();
        
        $stmt = $conn->query("SELECT COUNT(*) as records FROM stock_prices");
        $records = $stmt->fetch();
        
        $stmt = $conn->query("SELECT MIN(trade_date) as first_date, MAX(trade_date) as last_date FROM stock_prices");
        $dates = $stmt->fetch();
        
        $stmt = $conn->query("SELECT COUNT(DISTINCT ticker) as tickers FROM stock_prices");
        $tickers = $stmt->fetch();
        
        $period = 50;
        $stmt = $conn->query("SELECT period FROM load_status ORDER BY id DESC LIMIT 1");
        $periodData = $stmt->fetch();
        if ($periodData && $periodData['period'] > 0) {
            $period = $periodData['period'];
        }
        
        if ($status && isset($status['records_count']) && $status['records_count'] > 0 && $status['records_count'] < 1000) {
            $period = $status['records_count'];
        }
        
        return ['success' => true, 'data' => ['period' => $period, 'records' => (int)$records['records'], 'tickers' => (int)$tickers['tickers'], 'first_date' => $dates['first_date'], 'last_date' => $dates['last_date'], 'status' => $status['status'] ?? 'unknown']];
        
    } catch (Exception $e) {
        error_log("Ошибка в getLoadInfo: " . $e->getMessage());
        return ['success' => false, 'error' => 'Ошибка получения информации', 'message' => $e->getMessage()];
    }
}

function getStats($conn) {
    try {
        $stmt = $conn->query("SELECT COUNT(DISTINCT ticker) as companies, COUNT(*) as total_records, MIN(trade_date) as first_date, MAX(trade_date) as last_date FROM stock_prices");
        $stats = $stmt->fetch();
        
        return ['success' => true, 'data' => $stats];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Ошибка получения статистики', 'message' => $e->getMessage()];
    }
}

function getCompanies($conn) {
    global $POPULAR_TICKERS;
    
    try {
        $companies = [];
        
        foreach ($POPULAR_TICKERS as $ticker => $name) {
            $stmt = $conn->prepare("SELECT AVG(avg_price) as avg_price FROM stock_prices WHERE ticker = ? AND avg_price IS NOT NULL");
            $stmt->execute([$ticker]);
            $avg = $stmt->fetch();
            
            $stmt = $conn->prepare("SELECT close_price, trade_date FROM stock_prices WHERE ticker = ? AND close_price IS NOT NULL ORDER BY trade_date DESC LIMIT 1");
            $stmt->execute([$ticker]);
            $last = $stmt->fetch();
            
            $companies[] = ['ticker' => $ticker, 'name' => $name, 'avg_price' => $avg && $avg['avg_price'] ? round($avg['avg_price'], 2) : 0, 'last_price' => $last ? round($last['close_price'], 2) : 0, 'last_date' => $last ? $last['trade_date'] : null];
        }
        
        return ['success' => true, 'data' => $companies];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Ошибка получения данных компаний', 'message' => $e->getMessage()];
    }
}

function runForecast() {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $ticker = $input['ticker'] ?? 'SBER';
        $days = $input['days'] ?? 7;
        $model = $input['model'] ?? 'arma';
        
        $python_script = __DIR__ . '/forecast.py';
        $python_exe = 'C:\\Users\\Almaz\\AppData\\Local\\Programs\\Python\\Python311\\python.exe';
        
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $command = escapeshellarg($python_exe) . " " . escapeshellarg($python_script) . " " . escapeshellarg($ticker) . " " . escapeshellarg($days) . " " . escapeshellarg($model) . " 2>&1";
        } else {
            $command = escapeshellarg($python_exe) . " " . escapeshellarg($python_script) . " " . escapeshellarg($ticker) . " " . escapeshellarg($days) . " " . escapeshellarg($model) . " 2>&1";
        }
        
        $output = shell_exec($command);
        
        if ($output === null || $output === false) {
            return ['success' => false, 'message' => 'Не удалось выполнить Python скрипт'];
        }
        
        if (empty($output)) {
            return ['success' => false, 'message' => 'Пустой ответ от сервиса'];
        }
        
        if (preg_match('/\{.*\}/s', $output, $matches)) {
            $json_str = $matches[0];
            $result = json_decode($json_str, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log("JSON Error: " . json_last_error_msg());
                error_log("Output: " . substr($output, 0, 500));
                return ['success' => false, 'message' => 'Ошибка парсинга JSON: ' . json_last_error_msg(), 'debug' => substr($output, 0, 200)];
            }
            
            return $result;
        } else {
            return ['success' => false, 'message' => 'JSON не найден в выводе', 'debug' => substr($output, 0, 200)];
        }
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()];
    }
}

$result = process();
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
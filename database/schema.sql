CREATE DATABASE IF NOT EXISTS leverage_simulator
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE leverage_simulator;

CREATE TABLE price_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  symbol VARCHAR(20) NOT NULL,
  price_date DATE NOT NULL,
  open_price DECIMAL(18, 6) NOT NULL,
  high_price DECIMAL(18, 6) NOT NULL,
  low_price DECIMAL(18, 6) NOT NULL,
  close_price DECIMAL(18, 6) NOT NULL,
  volume BIGINT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_price_history_symbol_date (symbol, price_date),
  KEY idx_price_history_symbol (symbol),
  KEY idx_price_history_price_date (price_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE simulations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  base_symbol VARCHAR(20) NOT NULL DEFAULT 'QQQ',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_simulations_start_date (start_date),
  KEY idx_simulations_end_date (end_date),
  KEY idx_simulations_base_symbol (base_symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE simulation_scenarios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  simulation_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL,
  leverage_multiplier DECIMAL(5, 2) NOT NULL DEFAULT 1.00,
  investment_amount DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
  cash_amount DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_simulation_scenarios_simulation_id (simulation_id),

  CONSTRAINT fk_simulation_scenarios_simulation_id
    FOREIGN KEY (simulation_id)
    REFERENCES simulations (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE simulation_results (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  simulation_id BIGINT UNSIGNED NOT NULL,
  scenario_id BIGINT UNSIGNED NOT NULL,
  result_date DATE NOT NULL,
  asset_value DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
  cash_value DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
  total_value DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
  daily_return DECIMAL(12, 8) DEFAULT NULL,
  drawdown DECIMAL(12, 8) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_simulation_results_scenario_date (scenario_id, result_date),
  KEY idx_simulation_results_simulation_id (simulation_id),
  KEY idx_simulation_results_scenario_id (scenario_id),
  KEY idx_simulation_results_result_date (result_date),

  CONSTRAINT fk_simulation_results_simulation_id
    FOREIGN KEY (simulation_id)
    REFERENCES simulations (id)
    ON DELETE CASCADE,

  CONSTRAINT fk_simulation_results_scenario_id
    FOREIGN KEY (scenario_id)
    REFERENCES simulation_scenarios (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
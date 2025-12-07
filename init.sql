SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS `api_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `api_db`;

CREATE TABLE IF NOT EXISTS users (
                                     id INT AUTO_INCREMENT PRIMARY KEY,
                                     email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cars (
                                    id INT AUTO_INCREMENT PRIMARY KEY,
                                    user_id INT NOT NULL,
                                    brand VARCHAR(100) NOT NULL,
    model VARCHAR(100) NOT NULL,
    year INT NULL,
    initial_mileage INT DEFAULT 0,
    license_plate VARCHAR(50) NULL,
    photo LONGBLOB NULL,
    CONSTRAINT fk_cars_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS refuel_service_types (
                                                    id INT AUTO_INCREMENT PRIMARY KEY,
                                                    name VARCHAR(100) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO refuel_service_types (name)
VALUES ('Заправка'), ('Масло'), ('Сервис'), ('Штраф'), ('Страховка')
    ON DUPLICATE KEY UPDATE name = VALUES(name);

CREATE TABLE IF NOT EXISTS expenses (
                                        id INT AUTO_INCREMENT PRIMARY KEY,
                                        car_id INT NOT NULL,
                                        type_id INT NOT NULL,
                                        date DATE NOT NULL,
                                        cost DECIMAL(12,2) NOT NULL,
    mileage INT NULL,
    volume DECIMAL(10,3) NULL,
    price_per_liter DECIMAL(10,3) NULL,
    notes TEXT NULL,
    CONSTRAINT fk_expenses_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE,
    CONSTRAINT fk_expenses_type FOREIGN KEY (type_id) REFERENCES refuel_service_types(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS maintenance_schedule (
                                                    id INT AUTO_INCREMENT PRIMARY KEY,
                                                    car_id INT NOT NULL,
                                                    type VARCHAR(100) NOT NULL,
    due_mileage INT NULL,
    due_date DATE NULL,
    completed TINYINT(1) DEFAULT 0,
    description TEXT NULL,
    CONSTRAINT fk_maint_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
                                             id INT AUTO_INCREMENT PRIMARY KEY,
                                             user_id INT NOT NULL,
                                             car_id INT NOT NULL,
                                             message VARCHAR(255) NOT NULL,
    notification_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_read TINYINT(1) DEFAULT 0,
    email_sent TINYINT(1) DEFAULT 0,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_keys (
                                        id INT AUTO_INCREMENT PRIMARY KEY,
                                        user_id INT NOT NULL,
                                        api_key VARCHAR(255) NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_api_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO users (email, password, name)
VALUES ('demo@example.com', '$2y$10$hUCaExkb4.17KU7RyjIo4eOaNuA0fuCYw8h20E0moJihONCk.VH4u', 'Demo User')
    ON DUPLICATE KEY UPDATE name = VALUES(name);

SET @user_id = (SELECT id FROM users WHERE email = 'demo@example.com');

INSERT INTO cars (user_id, brand, model, year, initial_mileage, license_plate)
VALUES (@user_id, 'Toyota', 'Camry', 2017, 85000, 'A123BC777');

SET @car_id = LAST_INSERT_ID();

SET @t_refuel = (SELECT id FROM refuel_service_types WHERE name = 'Заправка');
SET @t_oil    = (SELECT id FROM refuel_service_types WHERE name = 'Масло');
SET @t_srv    = (SELECT id FROM refuel_service_types WHERE name = 'Сервис');
SET @t_fine   = (SELECT id FROM refuel_service_types WHERE name = 'Штраф');
SET @t_ins    = (SELECT id FROM refuel_service_types WHERE name = 'Страховка');

INSERT INTO expenses (car_id, type_id, date, cost, mileage, volume, price_per_liter, notes)
VALUES (@car_id, @t_refuel, '2025-01-10', 70.00, 85500, 40.0, 65.00, 'АЗС Лукойл'),
       (@car_id, @t_refuel, '2025-01-25', 75.00, 86080, 42.0, 65.48, 'Полный бак'),
       (@car_id, @t_refuel, '2025-02-10', 71.00, 86630, 41.0, 65.37, NULL),
       (@car_id, @t_oil, '2025-02-15', 42.00, 86700, NULL, NULL, 'Замена масла и фильтра'),
       (@car_id, @t_srv, '2025-02-20', 72.00, 86750, NULL, NULL, 'Щётки стеклоочистителя'),
       (@car_id, @t_refuel, '2025-02-28', 76.00, 87290, 43.0, 65.12, NULL),
       (@car_id, @t_refuel, '2025-03-10', 69.00, 87810, 39.0, 65.38, 'По дороге на работу'),
       (@car_id, @t_srv, '2025-03-12', 112.00, 87850, NULL, NULL, 'ТО: свечи, фильтры, тормоза'),
       (@car_id, @t_refuel, '2025-03-25', 77.00, 88390, 44.0, 65.91, NULL),
       (@car_id, @t_ins, '2025-04-01', 650.00, 88450, NULL, NULL, 'ОСАГО + КАСКО'),
       (@car_id, @t_refuel, '2025-04-08', 77.00, 88990, 40.5, 65.43, NULL),
       (@car_id, @t_refuel, '2025-04-20', 78.00, 89530, 41.2, 65.53, 'Трасса'),
       (@car_id, @t_fine, '2025-04-22', 35.00, 89600, NULL, NULL, 'Превышение скорости'),
       (@car_id, @t_refuel, '2025-05-05', 71.00, 90110, 42.5, 64.71, NULL),
       (@car_id, @t_srv, '2025-05-15', 114.00, 90200, NULL, NULL, 'Сход-развал'),
       (@car_id, @t_refuel, '2025-05-25', 72.00, 90730, 43.1, 66.12, NULL),
       (@car_id, @t_refuel, '2025-06-05', 71.00, 91280, 44.2, 65.61, NULL),
       (@car_id, @t_refuel, '2025-06-18', 73.00, 91840, 45.0, 65.56, 'Дальняя поездка'),
       (@car_id, @t_srv, '2025-06-20', 156.00, 91900, NULL, NULL, 'Балансировка колёс'),
       (@car_id, @t_refuel, '2025-06-30', 76.00, 92460, 46.0, 65.22, NULL);

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER DATABASE `api_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
                                     id INT AUTO_INCREMENT PRIMARY KEY,
                                     email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cars (
                                    id INT AUTO_INCREMENT PRIMARY KEY,
                                    user_id INT NOT NULL,
                                    brand VARCHAR(100) NOT NULL,
    model VARCHAR(100) NOT NULL,
    year INT NULL,
    initial_mileage INT DEFAULT 0,
    license_plate VARCHAR(50) NULL,
    photo LONGBLOB NULL,
    CONSTRAINT fk_cars_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS refuel_service_types (
                                                    id INT AUTO_INCREMENT PRIMARY KEY,
                                                    name VARCHAR(100) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO refuel_service_types (name)
VALUES ('Заправка'), ('Масло'), ('Сервис'), ('Штраф'), ('Страховка')
    ON DUPLICATE KEY UPDATE name = VALUES(name);

CREATE TABLE IF NOT EXISTS expenses (
                                        id INT AUTO_INCREMENT PRIMARY KEY,
                                        car_id INT NOT NULL,
                                        type_id INT NOT NULL,
                                        date DATE NOT NULL,
                                        cost DECIMAL(12,2) NOT NULL,
    mileage INT NULL,
    volume DECIMAL(10,3) NULL,
    price_per_liter DECIMAL(10,3) NULL,
    notes TEXT NULL,
    CONSTRAINT fk_expenses_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE,
    CONSTRAINT fk_expenses_type FOREIGN KEY (type_id) REFERENCES refuel_service_types(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS maintenance_schedule (
                                                    id INT AUTO_INCREMENT PRIMARY KEY,
                                                    car_id INT NOT NULL,
                                                    type VARCHAR(100) NOT NULL,
    due_mileage INT NULL,
    due_date DATE NULL,
    completed TINYINT(1) DEFAULT 0,
    description TEXT NULL,
    CONSTRAINT fk_maint_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
                                             id INT AUTO_INCREMENT PRIMARY KEY,
                                             user_id INT NOT NULL,
                                             car_id INT NOT NULL,
                                             message VARCHAR(255) NOT NULL,
    notification_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_read TINYINT(1) DEFAULT 0,
    email_sent TINYINT(1) DEFAULT 0,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_car FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_keys (
                                        id INT AUTO_INCREMENT PRIMARY KEY,
                                        user_id INT NOT NULL,
                                        api_key VARCHAR(255) NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_api_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (email, password, name)
VALUES ('admin@example.com', '$2y$10$eG71k9A1sTg1n7x5pH3bAu9yFJ3wJv3K8q3IYq4pQ1b6QeI8mK0aS', 'Admin')
    ON DUPLICATE KEY UPDATE name = VALUES(name);
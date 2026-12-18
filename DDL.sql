-- =====================================================================
--  Car Rental System - DDL
--  Introduction to Database Systems - Final Project
--  Engine: MySQL 8 / MariaDB 10.5+ (InnoDB)
--  WARNING: the first line drops the database, so re-running this
--  script wipes all data. Use it only during development.
-- =====================================================================

DROP DATABASE IF EXISTS car_rental;
CREATE DATABASE car_rental
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE car_rental;

-- ---------------------------------------------------------------------
-- 1. OFFICE  (master data)
-- ---------------------------------------------------------------------
CREATE TABLE office (
  office_id  INT          AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(60)  NOT NULL,
  country    VARCHAR(40)  NOT NULL,
  city       VARCHAR(40)  NOT NULL,
  address    VARCHAR(120),
  phone      VARCHAR(20)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. CAR_MODEL  (master data: specs shared by all cars of a model)
-- ---------------------------------------------------------------------
CREATE TABLE car_model (
  model_id      INT           AUTO_INCREMENT PRIMARY KEY,
  brand         VARCHAR(40)   NOT NULL,
  model_name    VARCHAR(40)   NOT NULL,
  body_type     VARCHAR(20)   NOT NULL,            -- sedan, SUV, hatchback...
  transmission  ENUM('manual','automatic') NOT NULL,
  fuel_type     ENUM('petrol','diesel','hybrid','electric') NOT NULL,
  seats         INT           NOT NULL,
  daily_rate    DECIMAL(10,2) NOT NULL,
  CONSTRAINT uq_model UNIQUE (brand, model_name),
  CONSTRAINT ck_model_seats CHECK (seats BETWEEN 1 AND 15),
  CONSTRAINT ck_model_rate  CHECK (daily_rate >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. CAR  (one row per physical car)
-- ---------------------------------------------------------------------
CREATE TABLE car (
  car_id     INT         AUTO_INCREMENT PRIMARY KEY,
  plate_id   VARCHAR(15) NOT NULL,
  model_id   INT         NOT NULL,
  office_id  INT         NOT NULL,                  -- office the car is based at
  year       INT         NOT NULL,
  color      VARCHAR(20),
  mileage    INT         NOT NULL DEFAULT 0,
  status     ENUM('active','rented','out_of_service') NOT NULL DEFAULT 'active',
  CONSTRAINT uq_car_plate UNIQUE (plate_id),
  CONSTRAINT ck_car_year    CHECK (year BETWEEN 1990 AND 2100),
  CONSTRAINT ck_car_mileage CHECK (mileage >= 0),
  CONSTRAINT fk_car_model  FOREIGN KEY (model_id)  REFERENCES car_model(model_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_car_office FOREIGN KEY (office_id) REFERENCES office(office_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_car_status (status),
  INDEX idx_car_office (office_id),
  INDEX idx_car_model  (model_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. CAR_STATUS_HISTORY  (timeline of statuses; end_time NULL = current)
--    Used by the report "status of all cars on a specific day".
-- ---------------------------------------------------------------------
CREATE TABLE car_status_history (
  history_id  INT      AUTO_INCREMENT PRIMARY KEY,
  car_id      INT      NOT NULL,
  status      ENUM('active','rented','out_of_service') NOT NULL,
  start_time  DATETIME NOT NULL,
  end_time    DATETIME NULL,
  CONSTRAINT ck_hist_range CHECK (end_time IS NULL OR end_time >= start_time),
  CONSTRAINT fk_hist_car FOREIGN KEY (car_id) REFERENCES car(car_id)
      ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_hist_car_time (car_id, start_time, end_time)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. CUSTOMER
--    password_hash holds the output of PHP password_hash() (never plain text)
-- ---------------------------------------------------------------------
CREATE TABLE customer (
  customer_id    INT          AUTO_INCREMENT PRIMARY KEY,
  first_name     VARCHAR(40)  NOT NULL,
  last_name      VARCHAR(40)  NOT NULL,
  email          VARCHAR(100) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  phone          VARCHAR(20),
  national_id    VARCHAR(20)  NOT NULL,
  license_no     VARCHAR(30),
  address        VARCHAR(120),
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_customer_email       UNIQUE (email),
  CONSTRAINT uq_customer_national_id UNIQUE (national_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. RESERVATION
--    start_date / end_date      = planned rental period
--    picked_up_at / returned_at = actual pick-up and return moments
-- ---------------------------------------------------------------------
CREATE TABLE reservation (
  reservation_id    INT           AUTO_INCREMENT PRIMARY KEY,
  customer_id       INT           NOT NULL,
  car_id            INT           NOT NULL,
  pickup_office_id  INT           NOT NULL,
  return_office_id  INT           NOT NULL,
  reserved_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  start_date        DATE          NOT NULL,
  end_date          DATE          NOT NULL,
  picked_up_at      DATETIME      NULL,
  returned_at       DATETIME      NULL,
  total_amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
  status            ENUM('reserved','picked_up','returned','cancelled')
                    NOT NULL DEFAULT 'reserved',
  CONSTRAINT ck_res_dates  CHECK (end_date >= start_date),
  CONSTRAINT ck_res_amount CHECK (total_amount >= 0),
  CONSTRAINT ck_res_actual CHECK (returned_at IS NULL
                                  OR (picked_up_at IS NOT NULL AND returned_at >= picked_up_at)),
  CONSTRAINT fk_res_customer FOREIGN KEY (customer_id) REFERENCES customer(customer_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_res_car FOREIGN KEY (car_id) REFERENCES car(car_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_res_pickup FOREIGN KEY (pickup_office_id) REFERENCES office(office_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_res_return FOREIGN KEY (return_office_id) REFERENCES office(office_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_res_car_dates (car_id, start_date, end_date),
  INDEX idx_res_customer  (customer_id),
  INDEX idx_res_dates     (start_date, end_date)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. PAYMENT  (a reservation can have several payments)
-- ---------------------------------------------------------------------
CREATE TABLE payment (
  payment_id      INT           AUTO_INCREMENT PRIMARY KEY,
  reservation_id  INT           NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  payment_date    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  method          ENUM('cash','card','online')          NOT NULL,
  status          ENUM('paid','pending','refunded')     NOT NULL DEFAULT 'paid',
  CONSTRAINT ck_pay_amount CHECK (amount > 0),
  CONSTRAINT fk_pay_res FOREIGN KEY (reservation_id) REFERENCES reservation(reservation_id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_pay_date (payment_date),
  INDEX idx_pay_res  (reservation_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- DOUBLE-BOOKING GUARD
-- A UNIQUE constraint cannot express "date ranges must not overlap", so
-- the database enforces it with triggers. PHP should ALSO check first
-- (to show a friendly message), but this is the last line of defence.
-- Two ranges overlap when: existing.start <= new.end AND existing.end >= new.start
-- If you import with phpMyAdmin, keep the DELIMITER lines as they are.
-- ---------------------------------------------------------------------
DELIMITER $$

CREATE TRIGGER trg_res_no_overlap_ins
BEFORE INSERT ON reservation
FOR EACH ROW
BEGIN
  IF NEW.status <> 'cancelled' AND EXISTS (
       SELECT 1 FROM reservation r
       WHERE r.car_id = NEW.car_id
         AND r.status <> 'cancelled'
         AND r.start_date <= NEW.end_date
         AND r.end_date   >= NEW.start_date
     ) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Car is already reserved for the selected dates';
  END IF;
END$$

CREATE TRIGGER trg_res_no_overlap_upd
BEFORE UPDATE ON reservation
FOR EACH ROW
BEGIN
  IF NEW.status <> 'cancelled' AND EXISTS (
       SELECT 1 FROM reservation r
       WHERE r.car_id = NEW.car_id
         AND r.reservation_id <> NEW.reservation_id
         AND r.status <> 'cancelled'
         AND r.start_date <= NEW.end_date
         AND r.end_date   >= NEW.start_date
     ) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Car is already reserved for the selected dates';
  END IF;
END$$

DELIMITER ;

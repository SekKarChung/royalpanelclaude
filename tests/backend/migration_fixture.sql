CREATE TABLE clients (client_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, password VARCHAR(255) NOT NULL, balance DECIMAL(20,8) NOT NULL DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE reset_log (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, token VARCHAR(225) NOT NULL UNIQUE, type INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE verify_log (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, token VARCHAR(225) NOT NULL UNIQUE, type INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE settings (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE payment_methods (id INT NOT NULL PRIMARY KEY, method_get VARCHAR(255) NOT NULL, method_type INT NOT NULL, method_visible INT NULL) ENGINE=InnoDB;
INSERT INTO clients (password,balance) VALUES ('synthetic-hash',123.45678901);
INSERT INTO reset_log (client_id,token,type) VALUES (1,'synthetic-historical',1);
INSERT INTO verify_log (client_id,token,type) VALUES (1,'synthetic-verification',1);
INSERT INTO payment_methods VALUES (9,'2checkout',2,1);

CREATE TABLE payments (payment_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, payment_method INT NOT NULL, payment_amount DECIMAL(20,8) NOT NULL) ENGINE=InnoDB;
INSERT INTO payments (payment_method,payment_amount) VALUES (44,12.34567890);

CREATE TABLE IF NOT EXISTS pagamentos (
    id_pagamento INT NOT NULL AUTO_INCREMENT,
    id_reserva INT NOT NULL,
    valor DECIMAL(10, 2) NOT NULL,
    data_pagamento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metodo ENUM('dinheiro', 'cartao', 'transferencia', 'mpesa', 'outro') NOT NULL,
    estado ENUM('pendente', 'pago', 'estornado') NOT NULL DEFAULT 'pago',
    referencia VARCHAR(100) NULL,
    PRIMARY KEY (id_pagamento),
    INDEX idx_pagamentos_reserva (id_reserva),
    CONSTRAINT fk_pagamentos_reserva
        FOREIGN KEY (id_reserva)
        REFERENCES reservas (id_reserva)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

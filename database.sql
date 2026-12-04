-- Base de données du mini-projet : dossiers médicaux + RBAC blockchain
-- Importer dans phpMyAdmin (ou : mysql -u root < database.sql). Crée la base `cabinet_medical`.
CREATE DATABASE IF NOT EXISTS cabinet_medical CHARACTER SET utf8mb4;
USE cabinet_medical;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id_utilisateur INT AUTO_INCREMENT PRIMARY KEY,
    nom            VARCHAR(100) NOT NULL,
    prenom         VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe   VARCHAR(255) NOT NULL,
    wallet_address VARCHAR(42) NULL UNIQUE      -- identité Ethereum ; le RÔLE, lui, est dans le contrat
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dossiers_medicaux (
    id_dossier     INT AUTO_INCREMENT PRIMARY KEY,
    patient_nom    VARCHAR(100) NOT NULL,
    patient_prenom VARCHAR(100) NOT NULL,
    date_naissance DATE NULL,
    diagnostic     VARCHAR(255) NOT NULL,
    traitement     TEXT NULL,
    notes          TEXT NULL,
    id_utilisateur INT NOT NULL,
    wallet_auteur  VARCHAR(42) NULL,
    date_creation  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS journal_acces (
    id_journal     INT AUTO_INCREMENT PRIMARY KEY,
    id_utilisateur INT NOT NULL,
    wallet         VARCHAR(42) NULL,
    action         VARCHAR(100) NOT NULL,
    autorise       TINYINT(1) NOT NULL,
    detail         VARCHAR(500) NULL,
    date_action    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

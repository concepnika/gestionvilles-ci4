-- camions_poids.sql — ajoute le poids du camion à la table camions.
--
-- Colonne nullable : les camions existants restent à NULL tant que le
-- poids n'est pas saisi. Aucun écran ne lit encore cette colonne.
-- À exécuter aussi sur les bases de dev et de prod (phpMyAdmin).

ALTER TABLE camions
    ADD COLUMN Poids DECIMAL(10,2) NULL DEFAULT NULL
        COMMENT 'Poids du camion'
        AFTER Modele;

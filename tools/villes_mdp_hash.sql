-- villes_mdp_hash.sql — élargit villesrecipiendaire.password pour les
-- hachages bcrypt (~60 octets ; marge à 255).
--
-- À exécuter AVANT de déployer le code haché : un bcrypt écrit dans
-- varbinary(50) serait tronqué → mot de passe inutilisable.
-- Le blob AES actuel tient dans la nouvelle taille : réversible.

ALTER TABLE villesrecipiendaire
    MODIFY `password` VARBINARY(255) NOT NULL;

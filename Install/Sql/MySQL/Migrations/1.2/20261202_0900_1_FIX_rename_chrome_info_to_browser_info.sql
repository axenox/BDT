-- Description: Renames bdt_run_feature.chrome_info to browser_info - the column holds the info of whatever browser ran the feature, not only Chrome. Renamed (not dropped and re-added) so existing run data is kept.
-- Author:      Gizem Bicer
-- Note:        CHANGE COLUMN instead of RENAME COLUMN so the migration also runs on MySQL 5.7 and MariaDB.

-- UP
ALTER TABLE bdt_run_feature
    CHANGE COLUMN chrome_info browser_info LONGTEXT NULL;

-- DOWN
ALTER TABLE bdt_run_feature
    CHANGE COLUMN browser_info chrome_info LONGTEXT NULL;

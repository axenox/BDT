-- Description: Renames bdt_run_feature.chrome_info to browser_info - the column holds the info of whatever browser ran the feature, not only Chrome. Renamed (not dropped and re-added) so existing run data is kept.
-- Author:      Gizem Bicer
-- Note:        chrome_info was added by 20261006_1200_1_FIX_missing_updates.sql with IF NOT EXISTS, so the rename is guarded
--              the same way: it only runs when chrome_info exists and browser_info does not yet.

-- UP
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'bdt_run_feature' AND column_name = 'chrome_info'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'bdt_run_feature' AND column_name = 'browser_info'
    ) THEN
        ALTER TABLE bdt_run_feature RENAME COLUMN chrome_info TO browser_info;
    END IF;
END
$$;

-- DOWN
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'bdt_run_feature' AND column_name = 'browser_info'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'bdt_run_feature' AND column_name = 'chrome_info'
    ) THEN
        ALTER TABLE bdt_run_feature RENAME COLUMN browser_info TO chrome_info;
    END IF;
END
$$;

-- Description: Renames bdt_run_feature.chrome_info to browser_info - the column holds the info of whatever browser ran the feature, not only Chrome. Renamed (not dropped and re-added) so existing run data is kept.
-- Author:      Gizem Bicer

-- UP
IF COL_LENGTH('dbo.bdt_run_feature', 'chrome_info') IS NOT NULL AND COL_LENGTH('dbo.bdt_run_feature', 'browser_info') IS NULL
EXEC sp_rename 'dbo.bdt_run_feature.chrome_info', 'browser_info', 'COLUMN';

-- DOWN
IF COL_LENGTH('dbo.bdt_run_feature', 'browser_info') IS NOT NULL AND COL_LENGTH('dbo.bdt_run_feature', 'chrome_info') IS NULL
EXEC sp_rename 'dbo.bdt_run_feature.browser_info', 'chrome_info', 'COLUMN';

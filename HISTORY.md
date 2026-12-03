# Release history

## in development

Big points

- Browser recovery is no longer named after Chrome: the Behat output and the log say `[Browser recovery]`
  (before: `[Chrome recovery]`) and name the browser through its manager, e.g. `The browser was lost
  (local Chrome, headless, port 9201) - restarting it ...`. Anything that searches logs for the old prefix
  must look for `[Browser recovery]`.
- The startup banner of each Behat process says `Browser:` instead of `Chrome:`. The browser tab in error
  details shows the name of the selected browser definition instead of always "Chrome".
- The web consoles and the scheduled test queue `BEHAT_TASKS` only run the BDT's own commands. Each
  accepted command is checked as a whole against a fixed list, so nothing can be appended to it.
- The scheduled test task runs `vendor\bin\action axenox.BDT:Behat init` before RunParallel, so every
  server has an up-to-date root `behat.yml`. The `BEHAT_TASKS` queue accepts exactly this command (no
  options); before, it refused it and the scheduled run did not start.
- Browsers are named definitions in `BROWSER.DEFINITIONS`, selected per run with `--browser` (default:
  `BROWSER.DEFAULT`).
- The unused `environment_vars.CHROME_API_URL` was removed from the configuration of the
  `BEHAT_TASKS` queue. Nothing read it.
- The RunParallel startup banner (console, final message and run log) names the lanes' browser in a line
  `Browser:  <description>, lanes on ports X-Y` (e.g. `Browser:  local Chrome, headless, lanes on ports
  9251-9300`); before, the same value stood in a line labelled `Chrome:`. Anything that parses the banner
  must look for `Browser:`.
- RunTest checks the configured browser executable before it reserves a port: a path that is not a file
  stops the run with `Browser executable is not a file: ...` under its run UID, the same message RunParallel
  gives before its run row. Before, the bad path surfaced only as a launch failure inside the Behat output.
- Leftover browsers of runs that were killed hard no longer block their port. When RunTest or a RunParallel
  lane finds a port of its band whose lock is free but which a browser of a dead BDT run still listens on,
  it kills that browser, removes its profile dir and uses the port (log line `BDT leftover reclaim: ...`).
  Before, every later run skipped that port, for hours. Only browsers whose profile is in THIS installation's
  `chrome_profiles` folder are ever stopped - never a browser of a user, of another program or of another BDT
  installation on the same server (which uses the same ports and profile names). Installations on one server
  should still use port bands that do not overlap, because a live browser of another installation keeps its port.
  Known limit: a RunTest browser started from a release folder that has since been deleted is no longer
  recognized as ours and must be stopped by hand. The same rule applies when a browser is about to be
  launched: a process on its launch port whose profile cannot be shown to be in this installation's
  `chrome_profiles` folder is refused with `Port <n> is occupied by a FOREIGN process ... Refusing to kill it`
  - before, a `\chrome_profiles\` path marker in its command line was enough to have it stopped.
- RunTest reclaims the `interactive<port>` profile dir of a dead RunTest (its port lock is free) before it
  starts, regardless of age (log line `BDT interactive leftover sweep: ...`); a dir whose port lock is held
  by a live session is never touched, and a browser of another installation with the same dir name is never
  stopped. It no longer runs the 6-hour age sweep over the whole profile folder.
- Every BDT cleanup (end of run, startup sweeps, a browser left on the port when a run starts) stops only
  browsers whose profile is in this installation's `chrome_profiles` folder. Before, a browser of another
  installation on the same server with a profile of the same name (e.g. `interactive9201`) could be stopped.
- RunParallel's age-based profile sweep waits at least as long as a run may last (granted lifetime plus the
  start margin; 6 hours when the lifetime is unknown), so the browser of a long concurrent run is no longer
  reaped as "abandoned".
- RunParallel lane configs are named `behat_scheduled_lane<N>_<port>.yml` (was `behat_scheduled_lane<N>.yml`)
  and deleted when the run ends. Two RunParallel runs at the same time no longer overwrite each other's lane
  configs. Lane configs a killed run left behind - and old `behat_scheduled_lane<N>.yml` files - are deleted
  at the start of the next RunParallel once they are older than a run may last, at least 6 hours (log line
  `BDT lane config sweep: Removed abandoned lane config ...`).
- A missing `PARALLEL.MAX_WORKERS` no longer stops RunParallel with `Required configuration key
  "PARALLEL.MAX_WORKERS" not found!`; it means 4 workers, the shipped value. A value below 1 is still refused.
- The "Configuration" block of a RunTest run log no longer shows a made-up `port 9222` in its `Browser:` line
  (e.g. `Browser: local Chrome, headless`). The port the run really uses is the one in the line above it
  (`Allocated port ...`).
- The default interactive port band of the local browser is `9201-9250` (was `9201-9251`, which shared port
  `9251` with the scheduled band `9251-9300`). It now matches the shipped config and the documentation.
- On Linux, stopping a browser kills its whole process group only when the browser process leads that group
  (as a browser BDT started itself does). Otherwise only that process is stopped, so a process group of e.g.
  the PHP or queue process is never killed. Known limit: for a browser process that does not lead its group
  (one found by a cleanup scan), its child processes are not killed explicitly; they are expected to exit
  with the browser process, but this is not yet verified on Linux.
- Waiting for a freshly started local browser measures time precisely (the logged `Chrome ready after ...
  ms` is no longer a multiple of 1000), and the browser log is no longer indented too deep after that wait.
- A remote browser (`RemoteChromeManager`) keeps its list of pre-existing tabs when closing this run's tabs
  fails, so a later stop still closes them; before, they counted as pre-existing and stayed open in the remote
  container. The failure is also written to the workbench log as a warning. Known limit: tabs left by an
  earlier PHP process are still treated as pre-existing.
- New app-config keys `RUN.BEHAT_CONFIG` and `RUN_TEST.TIMEOUT_SECONDS`. Key prefixes now say who reads a key:
  `RUN.*` RunTest and RunParallel, `RUN_TEST.*` RunTest only, `PARALLEL.*` RunParallel only.
  - `RUN.BEHAT_CONFIG` (not shipped) is the base `behat.yml` of both actions when `--behat_config` is not
    given. Order: `--behat_config` -> `RUN.BEHAT_CONFIG` set in the installation or user config ->
    `PARALLEL.BEHAT_CONFIG` set there -> either key in the shipped config -> the installation-root `behat.yml`.
    A value that is not a text is refused with `App config <key> must be a file name (string) ...`.
  - `RUN_TEST.TIMEOUT_SECONDS` (shipped: 7200) limits one whole RunTest run. Order: `RUN_TEST.TIMEOUT_SECONDS`
    set in the installation or user config -> `PARALLEL.WORKER_TIMEOUT_SECONDS` set there -> the shipped
    `RUN_TEST.TIMEOUT_SECONDS` -> 1800 s. An installation that set `PARALLEL.WORKER_TIMEOUT_SECONDS = 0` to
    switch RunTest's limit off keeps it off. RunTest's timeout error names the key the limit came from.
  - `PARALLEL.WORKER_TIMEOUT_SECONDS` now applies to RunParallel only (one feature per worker).
  - When a run takes a value from an old key, its run log says `Value taken from the legacy key <old key> - set
    <new key> instead; ...` (for `PARALLEL.BEHAT_CONFIG` in both actions, and for
    `PARALLEL.WORKER_TIMEOUT_SECONDS` in RunTest).
  - Every timeout key (`RUN_TEST.TIMEOUT_SECONDS`, `PARALLEL.WORKER_TIMEOUT_SECONDS`,
    `PARALLEL.WORKER_IDLE_TIMEOUT_SECONDS`) now only accepts a number. A typo such as `72OO`, an empty string,
    `null`, `true` or `false` is refused with `App config <key> must be a number of seconds ...`. Before, they
    were accepted silently: `true` meant a limit of 1 s, and all the others meant "no limit". `0` and negative
    numbers still mean "no limit".
  - `PARALLEL.MAX_WORKERS` now only accepts a whole number (`4` or `"4"`). Values such as `"4abc"`, `"2.9"`,
    `"abc"`, an empty string, `null`, `true` or `false` are refused with `App config PARALLEL.MAX_WORKERS must be
    a whole number of lanes ...`. Before, they were cut to a whole number silently (`"4abc"` ran 4 lanes, `"2.9"`
    ran 2, `true` ran 1) or refused with a misleading `got 0`. Values below 1 are still refused.
  - The refusal - and every other broken setting of a run (`RUN.BEHAT_CONFIG` that is not a text,
    `PARALLEL.MAX_WORKERS` below 1) - now appears when the run starts, naming the key, before a test-user slot,
    a run record, a port or a browser is taken. Before, RunTest read its timeout and RunParallel its timeouts
    and `PARALLEL.MAX_WORKERS` only after the run record existed and a browser or lane was reserved.
  - The old keys `PARALLEL.BEHAT_CONFIG` and `PARALLEL.WORKER_TIMEOUT_SECONDS` (for RunTest) are read only as
    a temporary fallback and will stop being read once every installation sets the new keys through the
    deployer config. Nothing has to change today, but operators should move their settings to the new keys.

BREAKING changes

- **The column `bdt_run_feature.chrome_info` is renamed to `browser_info`** (attribute `browser_info`, tab
  "Browser Info"). A migration renames it; existing run data is kept. Custom views, reports or apps that
  read `chrome_info` or the attribute `run_feature__chrome_info` must use the new name.
- **`ChromeHangException` is renamed to `BrowserHangException`.** Code that throws or catches it must use the
  new class name; there is no alias. Regenerate the autoloader (`php composer.phar dump-autoload`).
- **The constant `RunScope::CFG_BEHAT_CONFIG` was removed.** Code that used it must use
  `BdtConfig::RUN_BEHAT_CONFIG` (new key `RUN.BEHAT_CONFIG`), or `BdtConfig::resolveBehatConfigSetting()` to get
  the configured value with the legacy fallback; there is no alias.
- **Config resolvers return a `ConfigSetting` (value plus the key it came from).** `BdtConfig::resolveWorkerTimeout()`
  (was `?float`) and `BdtConfig::resolveMaxWorkers()` (was `int`) now return a `ConfigSetting`; read the value
  with `getValue()`. `RunScope::resolveBehatConfig()` takes the result of `BdtConfig::resolveBehatConfigSetting()`
  as a required third argument instead of reading the config itself. Config errors of these resolvers are
  `axenox\BDT\Exceptions\ConfigException` (a `RuntimeException`, so existing catch blocks still match).

- **RunTest / RunParallel options `--chrome_path`, `--chrome_endpoint` and `--base_url` were removed.**
  A browser is now a named definition in `BROWSER.DEFINITIONS` and is selected with `--browser=<name>`,
  or by `BROWSER.DEFAULT` when `--browser` is not given. Scheduler tasks and saved commands that still
  use a removed option fail with `The "--chrome_endpoint" option does not exist.` (or `--chrome_path`,
  `--base_url`).
  **Migration:** add a definition for the browser to `BROWSER.DEFINITIONS` (local Chrome with its
  `executable`, or a remote browser with `endpoint` and `base_url` - see
  [Setting up Chrome for testing](Docs/Setup/Setting_up_Chrome_for_testing.md)) and replace the removed
  options with `--browser=<name>`.
- **The feature-files console and the `BEHAT_TASKS` queue only accept the BDT's own commands.**
  Accepted forms, per consumer (either slash in `vendor/bin/...`):
  - **Rerun console** (Test Runs page):
    `vendor/bin/action axenox.BDT:RunTest|RunParallel --name=value ...` and
    `vendor/bin/action axenox.BDT:Behat init`.
  - **Feature-files console** ("Edit features" page): the two forms above, plus
    `vendor/bin/action axenox.BDT:Behat init --addApp=<app alias>` (e.g. `my.APP`) and
    `vendor/bin/behat "vendor/<path>.feature" --colors --dry-run` (path in double quotes, no `..` folder).
  - **Queue `BEHAT_TASKS`**: `vendor/bin/action axenox.BDT:RunTest|RunParallel --name=value ...` and
    `vendor/bin/action axenox.BDT:Behat init` (exact form, no options; the scheduled task runs it before
    RunParallel so the root `behat.yml` exists on every server).

  A value may contain letters (also umlauts), digits and `@ _ . : / \ , ~ = - +`; in double quotes
  additionally space, `&`, `|`, `(` and `)`.

  Now refused: any other command, and any other `vendor/bin/action` command; `git`; `whoami`; a direct
  `behat` call other than the dry-run form above (e.g. `vendor/bin/behat --init`, or `vendor/bin/Behat`
  with a capital B); `?` in a value; a quoted value ending in `/` or `\`; `"`, `%`, `!`, `;`, `$`, a
  backtick, `<`, `>`, `^` in a value; chained commands (`&`, `&&`, `|`, `;`, a line break after the
  command). A console answers `Command not allowed!`; the queue fails the task with
  `Command "..." not allowed in CLI queue "axenox.BDT.BEHAT_TASKS"!`.
  **Migration for scheduler tasks routed to `BEHAT_TASKS`:** one command per entry of `commands`, in
  exactly the form `vendor\bin\action axenox.BDT:RunTest|RunParallel --name=value ...` (put a value with
  spaces or `&&`/`||` in double quotes, e.g. `--tags="@A && @B"`) or `vendor\bin\action axenox.BDT:Behat init`.
  Anything else must move to its own
  queue. Old recorded commands on the Test Runs page that contain `?` or a removed option cannot be rerun
  from the console; start such a run again with a corrected command.

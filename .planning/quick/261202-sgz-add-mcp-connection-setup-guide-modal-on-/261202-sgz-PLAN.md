---
phase: 261202-sgz-add-mcp-connection-setup-guide-modal-on-
plan: 261202-sgz
type: execute
wave: 1
depends_on: []
files_modified:
  - app/Filament/Support/McpConnectionGuideAction.php
  - app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
  - app/Domain/Identity/ApiAbility.php
  - lang/cs/kokpit.php
  - tests/Feature/Api/McpConnectionGuideTest.php
autonomous: true
requirements: [MCP-01]

estimate:
  tokens: 55000
  raw_tokens: 55000
  tasks: 3
  confidence: low

must_haves:
  truths:
    - "On the API token screen an Admin sees a gray header button 'Připojení přes MCP' between 'Dokumentace API' and 'Nový API token'; it opens a modal whose footer holds only the button 'Zavřít' (no submit, no copy button in the footer)"
    - "The modal shows the MCP server URL derived at runtime with url('mcp'); with the URL root forced to a fictional example.com root, the URL entry, the Claude Code command and the JSON config all carry that root plus /mcp, and the class contains no scheme or host literal"
    - "The Claude Code command is exactly: claude mcp add --transport http kokpit <url> --header \"Authorization: Bearer VAS_TOKEN\"; the JSON config decodes to mcpServers.kokpit = {type: http, url: <url>, headers: {Authorization: 'Bearer ${KOKPIT_MCP_TOKEN}'}}; each sits in a read-only textarea with its own in-body copy button that copies that textarea and no other"
    - "The modal states only code-backed facts: an active Admin's bearer token, no OAuth, at least one of the MCP abilities (the list equals the ability gate of the registered POST /mcp route), tools listed only for the token's abilities, sensitive and archived articles unavailable, write-tool calls and other requests limited per token by kokpit.api.rate_limit.write and .read (shared with the REST API), and the answers 401, 403, 429 plus Czech tool errors"
    - "Every text of the button and modal is Czech and comes from translation keys under kokpit.api_tokens; the modal uses only Filament schema components and inline layout styles without colours, so it renders in light and dark mode without a custom Tailwind build"
    - "No real token is ever shown in the modal (placeholder VAS_TOKEN and the variable reference only), and a Partner cannot mount the guide action (403)"
  artifacts:
    - path: "app/Filament/Support/McpConnectionGuideAction.php"
      provides: "Header action factory make() plus the runtime builders url(), cliSnippet() and jsonSnippet() of the MCP connection guide modal"
      contains: "CopyToClipboardAction::make("
    - path: "app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php"
      provides: "mcpGuideAction() and its place in getHeaderActions() between docsAction() and createTokenAction()"
      contains: "mcpGuideAction()"
    - path: "app/Domain/Identity/ApiAbility.php"
      provides: "ApiAbility::mcp(), the four MCP ability cases in declaration order"
      contains: "public static function mcp()"
    - path: "lang/cs/kokpit.php"
      provides: "Czech strings kokpit.api_tokens.actions.mcp_guide and kokpit.api_tokens.mcp_guide.*"
      contains: "'mcp_guide' =>"
    - path: "tests/Feature/Api/McpConnectionGuideTest.php"
      provides: "Feature tests of the button, the modal, the runtime URL, the snippets, the copy pairing, the facts and the Partner refusal"
      contains: "mountAction('mcpGuide')"
  key_links:
    - from: "app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php"
      to: "app/Filament/Support/McpConnectionGuideAction.php"
      via: "getHeaderActions() returns docsAction(), mcpGuideAction() (which returns McpConnectionGuideAction::make()) and createTokenAction(), in that order"
      pattern: "McpConnectionGuideAction::make"
    - from: "app/Filament/Support/McpConnectionGuideAction.php"
      to: "routes/ai.php"
      via: "url('mcp') addresses the endpoint Mcp::web('/mcp', KokpitServer::class); the test asserts a POST route with uri mcp exists and its ability: gate equals ApiAbility::mcp()"
      pattern: "url\\('mcp'\\)"
    - from: "app/Filament/Support/McpConnectionGuideAction.php"
      to: "config/kokpit.php"
      via: "config('kokpit.api.rate_limit.read') and config('kokpit.api.rate_limit.write') read at render time, the values the api-read and api-write limiters of ApiServiceProvider use"
      pattern: "kokpit.api.rate_limit"
    - from: "app/Filament/Support/McpConnectionGuideAction.php"
      to: "resources/js/kokpit-clipboard.js"
      via: "CopyToClipboardAction::make() buttons and CopyToClipboardAction::sourceAttributes() textareas, one pair per Section, so findSource() (walk up to the first ancestor containing [data-kokpit-copy-source]) reaches the textarea of the same Section"
      pattern: "CopyToClipboardAction::sourceAttributes"
---

<objective>
Add an MCP connection setup guide to the API token screen: a header button next to the existing "Dokumentace API" button that opens an informational modal (close button only) explaining how an AI client connects to the Kokpit MCP server at /mcp. A modal only; no new page and no new route.

Purpose: the /mcp endpoint (Phase 24) exists, but an Admin who creates a token with MCP abilities has no in-app instructions for the URL, the header, the abilities, the limits or the error answers. The guide must state only what the code enforces, derive the URL at runtime, and never show or commit a real token or host.

Output: `app/Filament/Support/McpConnectionGuideAction.php` (new), the header action wired in `ListApiTokens`, `ApiAbility::mcp()`, Czech strings under `kokpit.api_tokens.mcp_guide`, and `tests/Feature/Api/McpConnectionGuideTest.php` (new).

Out of scope (do not touch): `routes/ai.php` and every other MCP runtime file, `docsAction()`/`showTokenAction()` behaviour, `resources/js/kokpit-clipboard.js`, `CopyToClipboardAction`, the existing `font-mono` class on the one-time token textarea (see interfaces), any custom theme or stylesheet, OAuth.
</objective>

<execution_context>
@~/.claude/gsd-core/workflows/execute-plan.md
@~/.claude/gsd-core/templates/summary.md
</execution_context>

<context>
@.planning/STATE.md
@.claude/CLAUDE.md
@app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
@app/Filament/Support/CopyToClipboardAction.php
@app/Filament/Support/PaymentLinkSection.php
@app/Domain/Identity/ApiAbility.php
@routes/ai.php
@app/Http/Middleware/ThrottleMcpCalls.php
@tests/Feature/Api/ApiTokenScreenTest.php
@tests/Support/ClickHandlerHtml.php

<interfaces>
Facts observed in the codebase and vendor during planning (Filament v5.12.0, laravel/mcp v1.3.0, laravel/sanctum 4.x):

- Endpoint: `routes/ai.php` registers `Mcp::web('/mcp', KokpitServer::class)` inside one group with `auth:sanctum`, `ability:knowledge:read,knowledge:write,crm:read,crm:write` (built from the four `ApiAbility` cases), `LabelMcpActivitySource`, `ThrottleMcpCalls`. `Mcp::web` registers POST (the server) plus GET and DELETE (405). The routes have no name, so the URL is built with `url('mcp')`, the same way `ListApiTokens::docsUrl()` uses `url(...)`. `Mcp::oauthRoutes()` is never called (OAuth deferred, PD-24-2).
- Server (`app/Mcp/Servers/KokpitServer.php`): Streamable HTTP, tools only (resources, prompts and completion methods are removed from the method map); instructions say a tool is listed only when the token carries its ability, error messages are Czech, sensitive and archived knowledge articles do not exist for the server.
- Who may connect (`app/Providers/ApiServiceProvider.php`, `config/sanctum.php`, requirement MCP-01): only the bearer token of an active Admin; a guest, malformed, revoked, expired, deactivated-Admin or Partner token gets 401. A token without any of the four MCP abilities gets 403 (Sanctum `MissingAbilityException` extends `AuthorizationException`; proven by `tests/Feature/Mcp/GetArticleToolTest.php` "answers an Admin token with no MCP ability 403"). `/mcp` always answers JSON (bootstrap/app.php `shouldRenderJsonWhen`).
- Limits (`ThrottleMcpCalls`, `ApiServiceProvider`): a `tools/call` of a write tool consumes the `api-write` limiter, every other request the `api-read` limiter; both are `Limit::perMinute(config('kokpit.api.rate_limit.write'|'read'))` keyed by the token id, read at request time (defaults 60 and 120). The REST routes use the same named limiters (`throttle:api-read`, `throttle:api-write`), and Laravel keys a named limiter by limiter name plus key, so a token used on both surfaces shares the buckets. Over the limit: 429 with `Retry-After` (seconds) and the Czech `mcp.errors.rate_limited` message.
- `ApiAbility` (`app/Domain/Identity/ApiAbility.php`): cases TimeRead, TimeWrite, FinanceRead, FinanceWrite, ContactsRead, KnowledgeRead, KnowledgeWrite, CrmRead, CrmWrite; `getLabel()` reads `kokpit.api_tokens.abilities.<value with : replaced by _>`; the descriptions live at `kokpit.api_tokens.ability_descriptions.<same key>` (knowledge_read, knowledge_write, crm_read, crm_write already exist and are MCP-specific). There is no MCP subset helper yet.
- Header actions: `ListApiTokens::getHeaderActions()` returns `[$this->docsAction(), $this->createTokenAction()]`; `docsAction()` is gray with `Heroicon::OutlinedBookOpen`. Filament page access is checked on mount and on every hydrate (`Filament\Pages\Concerns\CanAuthorizeAccess::hydrateCanAuthorizeAccess` aborts 403), so any action call by a Partner on this page is refused; the existing test "refuses a forged Livewire mount, create and revoke by a Partner" shows the pattern (mount as Admin, switch to Partner, `->call('mountAction', ...)->assertForbidden()`).
- Modal building blocks already used on this page or in the project: `Filament\Schemas\Components\Section`, `Text::make(string|Closure)` (with `->color('gray')`), `Callout`, `Actions::make([...])` inside a modal schema (the `usageDocs` link in `showTokenAction()`), `Filament\Infolists\Components\TextEntry` with `->state(closure)`, `->copyable()->copyMessage(...)` (precedent `PaymentLinkSection` for a URL) and `->fontFamily(FontFamily::Mono)` (renders the class `fi-font-mono`, which exists in the compiled `public/css/filament/filament/app.css`), read-only `Textarea` filled by `->fillForm(...)` with `->dehydrated(false)` (the `showToken` pattern). `Width::ThreeExtraLarge` and `Heroicon::OutlinedCpuChip` exist. `Action::modalSubmitAction(false)` hides the submit button; `->modalCancelActionLabel()` names the remaining close button. `CodeEntry` is NOT usable: `phiki/phiki` is not installed.
- Styling: there is no custom Filament theme (no `resources/css/filament/`); the Tailwind utility `font-mono` is NOT in Filament's compiled CSS (the one-time token textarea's `font-mono` class is a no-op today; leave it alone). Monospace in a textarea therefore needs an inline `font-family` style; inline styles must carry no colours, so light and dark mode follow the panel.
- Copy mechanism (`CopyToClipboardAction`, `resources/js/kokpit-clipboard.js`): `CopyToClipboardAction::make(name, label, copied, color)` returns a purely client-side button whose click expression is `kokpitCopyText($el, JSON.parse('...'))` (never a double quote); the script walks up from the button to the first ancestor that contains `[data-kokpit-copy-source]` and copies that textarea's value. With two snippets in one modal, each copy button must sit inside the same Section as its own textarea (a footer button would always reach the first textarea). `tests/Support/ClickHandlerHtml::problems(array{value, attributes})` reports a broken click attribute; `button()` returns only the first match, so the new test parses the modal HTML itself with `Dom\HTMLDocument::createFromString(...)` the way `ClickHandlerHtml` does.
- Claude Code syntax, verified against the official Claude Code MCP documentation during planning: `claude mcp add --transport http <name> <url> --header "Authorization: Bearer <token>"`; the default scope is local (current project only, stored in the user's Claude config, not in the repository); `claude mcp list` shows the connection status. `.mcp.json` (project scope, project root) has the shape `mcpServers.<name>` with `type` `http`, `url` and `headers`; `${VAR}` expansion works in `url` and `headers`; `KOKPIT_MCP_TOKEN` is not one of the credential variable names Claude Code blanks out. gitleaks with the repository config reports no finding for either snippet (checked during planning).
- Tests: `Canary::admin()`, `Canary::partnerFor(ApiFixtures::client()->id)`, `Filament::setCurrentPanel(Filament::getPanel('admin'))`, `Livewire::test(ListApiTokens::class)`, `->mountAction(...)`, `->assertActionMounted(...)`, `->assertMountedActionModalSee([...])`, `->assertSchemaStateSet([...])` (targets the mounted action's schema), `$page->getMountedActionModalHtml()`, `$page->instance()->getMountedAction()->getVisibleModalFooterActions()` (keyed by action name; the submit button is `submit`, the close button `cancel`), `$page->instance()->getCachedHeaderActions()` (list in order). Pest loads every test file into one namespace, so helper functions in the new file carry the prefix `mcpGuide`.
- Tooling: worktrees have no `vendor/` and no database. In a worktree run only `php -l`, the grep gates and `scripts/check-sensitive.sh`; Pest, PHPStan and Pint run after the merge into the HEAD branch, in DDEV (project CLAUDE.md).
</interfaces>
</context>

<tasks>

<task type="tracer">
  <name>Task 1: Header button "Připojení přes MCP" opens a close-only modal that shows the runtime MCP URL</name>
  <files>app/Filament/Support/McpConnectionGuideAction.php, app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php, lang/cs/kokpit.php, tests/Feature/Api/McpConnectionGuideTest.php</files>
  <behavior>
    - Header actions of ListApiTokens, by name and in order: docs, mcpGuide, createToken.
    - mcpGuide: label 'Připojení přes MCP', color gray, icon Heroicon::OutlinedCpuChip.
    - Mounting mcpGuide: modal heading 'Připojení AI klienta přes MCP'; visible footer actions are exactly ['cancel'] with the label 'Zavřít'.
    - With URL::forceRootUrl('https://app.example.com'), McpConnectionGuideAction::url() returns 'https://app.example.com/mcp'.
    - The mounted modal shows McpConnectionGuideAction::url() and the texts 'Adresa serveru' and 'Transport HTTP (Streamable HTTP). Server nabízí jen nástroje, žádné zdroje ani prompty.'
    - A POST route with uri 'mcp' is registered (the URL points at a real endpoint).
  </behavior>
  <action>
Wire one path end to end: button, modal, runtime URL, Czech strings, test.

1. New class `app/Filament/Support/McpConnectionGuideAction.php`, `final class McpConnectionGuideAction` in namespace `App\Filament\Support`, following the static-factory shape of `PayByCardAction` and `CopyToClipboardAction`. English docblock: what the modal is, that it is informational (close only), that every statement it shows is backed by code (name routes/ai.php, ApiServiceProvider, ThrottleMcpCalls, KokpitServer), and that the URL comes from the url helper at runtime so no host is ever stored. Public static methods for now: `url(): string` returning exactly `url('mcp')` (no constant, no config read, no scheme or host literal anywhere in the class), and `make(): Action` returning `Action::make('mcpGuide')` with: label `__('kokpit.api_tokens.actions.mcp_guide')`, icon `Heroicon::OutlinedCpuChip`, color `gray`, `modalHeading(__('kokpit.api_tokens.mcp_guide.heading'))`, `modalDescription(__('kokpit.api_tokens.mcp_guide.description'))`, `modalWidth(Width::ThreeExtraLarge)`, `modalSubmitAction(false)`, `modalCancelActionLabel(__('kokpit.api_tokens.mcp_guide.close'))`, no `action()` callback, and a schema whose first element is a `Section` headed `__('kokpit.api_tokens.mcp_guide.server.heading')` containing a `TextEntry::make('mcp_url')` (label `server.url`, `->state(static fn (): string => self::url())`, `->fontFamily(FontFamily::Mono)`, `->copyable()->copyMessage(__('kokpit.api_tokens.mcp_guide.server.copied'))`, `->extraAttributes(['style' => 'overflow-wrap: anywhere;'])` as in the token modal) followed by `Text::make(__('kokpit.api_tokens.mcp_guide.server.transport'))->color('gray')`. Use only Filament schema components; no Blade view, no custom CSS classes, no colour in any inline style (light and dark mode follow the panel).

2. `ListApiTokens`: add `public function mcpGuideAction(): Action` returning `McpConnectionGuideAction::make()`, placed after `docsAction()`, and change `getHeaderActions()` to return `[$this->docsAction(), $this->mcpGuideAction(), $this->createTokenAction()]`. Update the class docblock sentence about "the two actions of the screen" so it also mentions the MCP guide (informational, no state). Nothing else in the page changes.

3. `lang/cs/kokpit.php`, inside `api_tokens`: add `'mcp_guide' => 'Připojení přes MCP'` to `actions` after `docs`, and a new group `'mcp_guide' => [...]` after `one_time` with exactly these Czech strings (NFC, straight quotes only):
   - heading: Připojení AI klienta přes MCP
   - description: Kokpit má server MCP, přes který AI klient, například Claude Code, pracuje se znalostmi, klienty, projekty a úkoly. Co klient smí, určují oprávnění jeho API tokenu.
   - close: Zavřít
   - server.heading: Adresa serveru
   - server.url: Adresa
   - server.copied: Adresa byla zkopírována
   - server.transport: Transport HTTP (Streamable HTTP). Server nabízí jen nástroje, žádné zdroje ani prompty.

4. New test file `tests/Feature/Api/McpConnectionGuideTest.php`: `declare(strict_types=1)`, a header comment in English (what the guide is, that every value is fictional and the root URL is a fictional example.com root), `beforeEach` as in `ApiTokenScreenTest` but without the password and TOTP setup (set the admin panel, `Canary::admin()`, `actingAs`). Tests for every behavior line above: header action order through `getCachedHeaderActions()` names; label, color and icon of the action (Filament action assertions or the cached action's getters); mount, heading and footer keys plus the close label; `url()` under `URL::forceRootUrl` with the exact expected string from the behavior block (pure call, no Livewire); the mounted modal sees `McpConnectionGuideAction::url()` and the two texts; the POST route with uri `mcp` exists (walk `Route::getRoutes()->getRoutes()`, match `uri() === 'mcp'` and `POST` in `methods()`). Fictional data only; no hostname other than the example.com root.

Commit per the user's Conventional Commits standard (for example `feat(api-tokens): add MCP connection guide modal`; add a `Refs:` footer only if the current branch name contains an issue key), after `git status`, `git diff --staged` and `scripts/check-sensitive.sh`; never bypass the lefthook hook.
  </action>
  <verify>
    <automated>php -l app/Filament/Support/McpConnectionGuideAction.php && php -l app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php && php -l lang/cs/kokpit.php && php -l tests/Feature/Api/McpConnectionGuideTest.php && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php | grep -c 'mcpGuideAction()')" -ge 2 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF "url('mcp')")" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cE 'https?://')" -eq 0 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cE 'dark:|->view\(')" -eq 0 && test "$(grep -cF "'mcp_guide' =>" lang/cs/kokpit.php)" -ge 2 && test "$(grep -cF 'Připojení přes MCP' lang/cs/kokpit.php)" -ge 1 && test "$(grep -cF "mountAction('mcpGuide')" tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && test "$(grep -cF 'forceRootUrl' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && scripts/check-sensitive.sh app/Filament/Support/McpConnectionGuideAction.php app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php lang/cs/kokpit.php tests/Feature/Api/McpConnectionGuideTest.php</automated>
    <automated>Post-merge on the HEAD branch: ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Api/McpConnectionGuideTest.php tests/Feature/Api/ApiTokenScreenTest.php</automated>
    <!-- gate baselines (comment lines filtered in app files; the new class and the new test file are absent at HEAD, counted as 0): mcpGuideAction() in ListApiTokens [HEAD=0 EXPECT>=2]; url('mcp') in new class [HEAD=0 EXPECT>=1]; scheme literal in new class, regression guard [HEAD=0 EXPECT==0 @5f2f9de5 GUARD MUTATION: a hard-coded scheme and host typed into url() or a snippet instead of the url helper]; dark-variant or Blade view in new class, regression guard [HEAD=0 EXPECT==0 @5f2f9de5 GUARD MUTATION: a custom Blade view or a dark-variant utility class that needs a custom Tailwind build]; 'mcp_guide' => in lang [HEAD=0 EXPECT>=2]; button label in lang [HEAD=0 EXPECT>=1]; mountAction('mcpGuide') in test [HEAD=0 EXPECT>=1]; forceRootUrl in test [HEAD=0 EXPECT>=1] -->
  </verify>
  <done>The gray button sits between "Dokumentace API" and "Nový API token" and opens a modal with the heading, the description, the copyable runtime URL and the transport line, with only "Zavřít" in the footer; the gates pass in the worktree and the new tests pass after the merge.</done>
</task>

<task type="auto" tdd="true">
  <name>Task 2: The modal gives a copyable Claude Code command and a JSON config with the runtime URL and a placeholder token</name>
  <files>app/Filament/Support/McpConnectionGuideAction.php, lang/cs/kokpit.php, tests/Feature/Api/McpConnectionGuideTest.php</files>
  <behavior>
    - With URL::forceRootUrl('https://app.example.com'): cliSnippet() === 'claude mcp add --transport http kokpit https://app.example.com/mcp --header "Authorization: Bearer VAS_TOKEN"'
    - With the same root: json_decode(jsonSnippet(), true, 512, JSON_THROW_ON_ERROR) === ['mcpServers' => ['kokpit' => ['type' => 'http', 'url' => 'https://app.example.com/mcp', 'headers' => ['Authorization' => 'Bearer ${KOKPIT_MCP_TOKEN}']]]] (single-quoted PHP string in the test, so ${...} is literal)
    - jsonSnippet() is pretty-printed (contains a newline) with unescaped slashes (contains '/mcp', not '\/mcp'); neither snippet contains '|' (a Sanctum plain token always does)
    - Mounted modal: assertSchemaStateSet(['mcp_cli' => McpConnectionGuideAction::cliSnippet(), 'mcp_json' => McpConnectionGuideAction::jsonSnippet()]); it sees 'Claude Code (příkazová řádka)', 'Konfigurace JSON' and the two help texts with their placeholders filled
    - Copy pairing: the modal HTML has exactly two buttons whose x-on:click contains 'kokpitCopyText'; for each, ClickHandlerHtml::problems(...) === []; walking parentElement from each button to the first ancestor whose querySelector('[data-kokpit-copy-source]') is not null reaches the textarea with data-kokpit-mcp-snippet 'cli' for the button labelled 'Zkopírovat příkaz' and 'json' for the button labelled 'Zkopírovat konfiguraci'
    - Footer still exactly ['cancel']
    - No leak: after $this->admin->createToken('Example MCP client', ['knowledge:read']), the mounted modal HTML does not contain the secret part (after '|') of that plain token
  </behavior>
  <action>
Write the tests from the behavior block first in `tests/Feature/Api/McpConnectionGuideTest.php`, then the code.

1. `McpConnectionGuideAction`: add private constants for the client server name `kokpit`, the token placeholder `VAS_TOKEN` and the environment variable `KOKPIT_MCP_TOKEN`. Add `public static function cliSnippet(): string` that builds exactly `claude mcp add --transport http ` + server name + space + `self::url()` + ` --header "Authorization: Bearer ` + placeholder + `"` (syntax verified against the Claude Code docs, see interfaces). Add `public static function jsonSnippet(): string` that returns `json_encode` of the nested array mcpServers > server name > type `http`, url `self::url()`, headers > Authorization `Bearer ${` + variable + `}` with `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR`; build the dollar-brace text with single-quoted PHP strings and concatenation (never double-quoted interpolation). The modal never reads, holds or shows a real token.

2. Extend the schema of `make()` after the server Section with two Sections, one per snippet (per the copy mechanism in interfaces, each copy button lives inside the Section of its own textarea, never in the modal footer):
   - Section `cli.heading`: `Text::make(__('kokpit.api_tokens.mcp_guide.cli.help', ['placeholder' => <placeholder constant>]))->color('gray')`; `Textarea::make('mcp_cli')` with label `cli.label`, `readOnly()`, `dehydrated(false)`, `rows(3)`, and `extraInputAttributes` holding an inline style with only a monospace font stack and wrapping (font-family ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; white-space pre-wrap; overflow-wrap anywhere), `x-on:focus` and `x-on:click` set to `$el.select()` as in the token modal, `data-kokpit-mcp-snippet` set to `cli`, and the spread of `CopyToClipboardAction::sourceAttributes()`; then `Actions::make([CopyToClipboardAction::make('copyMcpCli', __('kokpit.api_tokens.mcp_guide.cli.copy'), __('kokpit.api_tokens.mcp_guide.cli.copied'), 'gray')])`.
   - Section `json.heading`: the same shape with `json.help` (replacement `variable` = the environment variable constant), `Textarea::make('mcp_json')` with label `json.label`, rows equal to the line count of `jsonSnippet()`, the same style (white-space pre instead of pre-wrap is acceptable for JSON, with overflow-x auto), `data-kokpit-mcp-snippet` `json`, and `CopyToClipboardAction::make('copyMcpJson', ... json.copy, ... json.copied, 'gray')`.
   - Add `->fillForm(static fn (): array => ['mcp_cli' => self::cliSnippet(), 'mcp_json' => self::jsonSnippet()])` to the action.
   Do not use the Tailwind class font-mono (absent from Filament's compiled CSS) and do not add colours.

3. `lang/cs/kokpit.php`, group `api_tokens.mcp_guide`, add:
   - cli.heading: Claude Code (příkazová řádka)
   - cli.help: Místo :placeholder vložte token, který se zobrazil při jeho vytvoření. Bez volby --scope se server uloží jen pro aktuální projekt. Stav připojení ověříte příkazem claude mcp list.
   - cli.label: Příkaz
   - cli.copy: Zkopírovat příkaz
   - cli.copied: Příkaz byl zkopírován
   - json.heading: Konfigurace JSON
   - json.help: Soubor .mcp.json v kořeni projektu, který čte Claude Code. Token se dosadí z proměnné prostředí :variable, takže soubor žádný token neobsahuje. U jiného klienta MCP zadejte stejnou adresu, transport HTTP a hlavičku Authorization podle jeho dokumentace.
   - json.label: Obsah souboru .mcp.json
   - json.copy: Zkopírovat konfiguraci
   - json.copied: Konfigurace byla zkopírována

4. Tests: implement every behavior line. For the copy pairing add one helper `mcpGuideCopyButtons(string $html): list<array{value: string, attributes: list<string>, label: string, snippet: ?string}>` that parses the modal HTML with `Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR)` (as `ClickHandlerHtml` does), collects each `button` whose `x-on:click` contains `kokpitCopyText`, records the attribute value, the attribute names, the trimmed text content, and the `data-kokpit-mcp-snippet` of the textarea found by the same upward walk as `findSource()` in `resources/js/kokpit-clipboard.js`. Pass `['value' => ..., 'attributes' => ...]` to `ClickHandlerHtml::problems()`. For the leak test use the plain token returned by `createToken` and assert on `getMountedActionModalHtml()`.

Commit per the user's Conventional Commits standard (for example `feat(api-tokens): add Claude Code and JSON examples to the MCP guide`), after `git status`, `git diff --staged` and `scripts/check-sensitive.sh`; never bypass the hook.
  </action>
  <verify>
    <automated>php -l app/Filament/Support/McpConnectionGuideAction.php && php -l lang/cs/kokpit.php && php -l tests/Feature/Api/McpConnectionGuideTest.php && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF 'CopyToClipboardAction::make(')" -ge 2 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF 'CopyToClipboardAction::sourceAttributes()')" -ge 2 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF 'JSON_UNESCAPED_SLASHES')" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF "'VAS_TOKEN'")" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF "'KOKPIT_MCP_TOKEN'")" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cE 'https?://')" -eq 0 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cE 'dark:|->view\(')" -eq 0 && test "$(grep -cF 'Zkopírovat příkaz' lang/cs/kokpit.php)" -ge 1 && test "$(grep -cF 'Zkopírovat konfiguraci' lang/cs/kokpit.php)" -ge 1 && test "$(grep -cF 'claude mcp add --transport http kokpit' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && test "$(grep -cF 'ClickHandlerHtml::problems' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && test "$(grep -cF 'data-kokpit-copy-source' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && scripts/check-sensitive.sh app/Filament/Support/McpConnectionGuideAction.php lang/cs/kokpit.php tests/Feature/Api/McpConnectionGuideTest.php</automated>
    <automated>Post-merge on the HEAD branch: ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Api/McpConnectionGuideTest.php tests/Feature/Api/ApiTokenScreenTest.php</automated>
    <!-- gate baselines (comment lines filtered in the class; the class and the test file are absent at HEAD, counted as 0, and every count below is also 0 after Task 1): CopyToClipboardAction::make( [HEAD=0 EXPECT>=2]; sourceAttributes() [HEAD=0 EXPECT>=2]; JSON_UNESCAPED_SLASHES [HEAD=0 EXPECT>=1]; 'VAS_TOKEN' [HEAD=0 EXPECT>=1]; 'KOKPIT_MCP_TOKEN' [HEAD=0 EXPECT>=1]; scheme literal, regression guard [HEAD=0 EXPECT==0 @5f2f9de5 GUARD MUTATION: a hard-coded scheme and host typed into a snippet builder]; dark-variant or Blade view, regression guard [HEAD=0 EXPECT==0 @5f2f9de5 GUARD MUTATION: a custom Blade view or a dark-variant utility class for the snippet blocks]; 'Zkopírovat příkaz' in lang [HEAD=0 EXPECT>=1]; 'Zkopírovat konfiguraci' in lang [HEAD=0 EXPECT>=1]; CLI literal in test [HEAD=0 EXPECT>=1]; ClickHandlerHtml::problems in test [HEAD=0 EXPECT>=1]; data-kokpit-copy-source in test [HEAD=0 EXPECT>=1] -->
  </verify>
  <done>The modal shows the Claude Code command and the .mcp.json config with the runtime URL, the placeholder VAS_TOKEN and the variable reference; each has an in-section copy button that copies its own textarea; the footer is still close-only; no real token can appear; the gates pass in the worktree and the tests pass after the merge.</done>
</task>

<task type="auto" tdd="true">
  <name>Task 3: The modal states who may connect, which abilities, the limits and the error answers, all derived from code</name>
  <files>app/Domain/Identity/ApiAbility.php, app/Filament/Support/McpConnectionGuideAction.php, lang/cs/kokpit.php, tests/Feature/Api/McpConnectionGuideTest.php</files>
  <behavior>
    - ApiAbility::mcp() === [ApiAbility::KnowledgeRead, ApiAbility::KnowledgeWrite, ApiAbility::CrmRead, ApiAbility::CrmWrite]
    - Drift guard: the values of ApiAbility::mcp(), sorted, equal the sorted list after 'ability:' in the gathered middleware of the registered POST route with uri 'mcp'
    - Mounted modal sees the label and the description of every ApiAbility::mcp() case ('Čtení znalostí', 'Zápis znalostí', 'Čtení klientů, projektů a úkolů', 'Zápis úkolů' and their existing ability_descriptions texts) and sees none of 'Čtení času', 'Zápis času', 'Čtení financí', 'Zápis financí', 'Čtení kontaktů'
    - Mounted modal sees the access texts (bearer and OAuth, who, tools) verbatim
    - With config kokpit.api.rate_limit.read = 117 and .write = 59 set before mounting, the modal sees __('kokpit.api_tokens.mcp_guide.limits.body', ['read' => 117, 'write' => 59]) and it contains '117' and '59'
    - Mounted modal sees the four error texts (401, 403, 429, tool errors) verbatim
    - Partner: mount the page as the Admin, switch to Canary::partnerFor(ApiFixtures::client()->id), then ->call('mountAction', 'mcpGuide') is forbidden
  </behavior>
  <action>
Write the tests from the behavior block first, then the code.

1. `ApiAbility`: add `public static function mcp(): array` (docblock `@return list<self>`) returning the four MCP cases KnowledgeRead, KnowledgeWrite, CrmRead, CrmWrite in declaration order, with an English docblock saying these are the abilities of the one /mcp endpoint and that a test keeps the list equal to the ability gate of routes/ai.php. Do not change routes/ai.php or any other caller (the existing audit tests declare the MCP abilities literally on purpose).

2. `McpConnectionGuideAction::make()`: insert, between the server Section and the two snippet Sections, a Section `access.heading` containing `Text` lines for `access.bearer` and `access.who`, then one `TextEntry` per `ApiAbility::mcp()` case (name `mcp_ability_` plus the value with `:` replaced by `_`, label `$ability->getLabel()`, state the translation `kokpit.api_tokens.ability_descriptions.` plus that same key), then a `Text` line for `access.tools`. After the snippet Sections add a last Section `limits.heading` containing `Text::make(static fn (): string => __('kokpit.api_tokens.mcp_guide.limits.body', ['read' => (int) config('kokpit.api.rate_limit.read'), 'write' => (int) config('kokpit.api.rate_limit.write')]))` (a closure, so the values are read at render time from the same keys the api-read and api-write limiters use) and `Text` lines for `limits.unauthorized`, `limits.forbidden`, `limits.rate_limited` and `limits.tools`, gray where they are secondary. State nothing that is not listed here.

3. `lang/cs/kokpit.php`, group `api_tokens.mcp_guide`, add (each statement is backed by the code facts in interfaces):
   - access.heading: Přihlášení a oprávnění
   - access.bearer: Klient posílá API token v hlavičce Authorization jako Bearer token. Přihlášení přes OAuth server nenabízí, klient proto musí umět poslat vlastní hlavičku.
   - access.who: Připojit se lze jen tokenem aktivního administrátora, který má alespoň jedno z těchto oprávnění. Token vytvoříte tlačítkem Nový API token.
   - access.tools: Klient uvidí a smí volat jen nástroje oprávnění, která token má. Citlivé a archivované články znalostí přes MCP dostupné nejsou.
   - limits.heading: Limity a chyby
   - limits.body: Volání zapisovacích nástrojů: nejvýše :write za minutu. Ostatní požadavky: nejvýše :read za minutu. Limity platí pro každý token zvlášť; používá-li token i REST API, počítají se do stejných limitů.
   - limits.unauthorized: 401: token chybí, je neplatný, vypršel nebo byl zneplatněn, případně nepatří aktivnímu administrátorovi.
   - limits.forbidden: 403: token nemá žádné z oprávnění pro MCP.
   - limits.rate_limited: 429: limit je vyčerpaný; hlavička Retry-After uvádí, za kolik sekund to lze zkusit znovu.
   - limits.tools: Chyby jednotlivých nástrojů vrací server česky v odpovědi nástroje.

4. Tests: implement every behavior line in `tests/Feature/Api/McpConnectionGuideTest.php`. For the drift guard add a helper `mcpGuideRouteAbilities(): list<string>` that finds the POST route with uri `mcp`, filters its `gatherMiddleware()` for the string entry starting with `ability:`, expects exactly one, and returns the exploded, sorted list. Set the limit config with `config()->set(...)` before `Livewire::test(...)`. Use the Partner refusal pattern of `ApiTokenScreenTest` ("refuses a forged Livewire mount ...").

Commit per the user's Conventional Commits standard (for example `feat(api-tokens): state MCP access, limits and errors in the guide`), after `git status`, `git diff --staged` and `scripts/check-sensitive.sh`; never bypass the hook. Confirm with `git diff --stat` against the branch base that routes/ai.php is untouched.
  </action>
  <verify>
    <automated>php -l app/Domain/Identity/ApiAbility.php && php -l app/Filament/Support/McpConnectionGuideAction.php && php -l lang/cs/kokpit.php && php -l tests/Feature/Api/McpConnectionGuideTest.php && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Domain/Identity/ApiAbility.php | grep -cF 'public static function mcp()')" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF 'ApiAbility::mcp()')" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF "config('kokpit.api.rate_limit.read')")" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cF "config('kokpit.api.rate_limit.write')")" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cE 'https?://')" -eq 0 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Filament/Support/McpConnectionGuideAction.php | grep -cE 'dark:|->view\(')" -eq 0 && test "$(grep -cF 'Retry-After' lang/cs/kokpit.php)" -ge 1 && test "$(grep -cF 'OAuth' lang/cs/kokpit.php)" -ge 1 && test "$(grep -cF 'gatherMiddleware' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && test "$(grep -cF 'kokpit.api.rate_limit' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && test "$(grep -cF 'partnerFor' tests/Feature/Api/McpConnectionGuideTest.php)" -ge 1 && scripts/check-sensitive.sh app/Domain/Identity/ApiAbility.php app/Filament/Support/McpConnectionGuideAction.php lang/cs/kokpit.php tests/Feature/Api/McpConnectionGuideTest.php</automated>
    <automated>Post-merge on the HEAD branch: ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Api/McpConnectionGuideTest.php tests/Feature/Api/ApiTokenScreenTest.php tests/Feature/Mcp/McpServerTest.php tests/Audit/McpAccessTest.php</automated>
    <!-- gate baselines (comment lines filtered in app files; the class and the test file are absent at HEAD, counted as 0, and every count below is also 0 after Task 2): mcp() in ApiAbility [HEAD=0 EXPECT>=1]; ApiAbility::mcp() in class [HEAD=0 EXPECT>=1]; rate_limit.read config read in class [HEAD=0 EXPECT>=1]; rate_limit.write config read in class [HEAD=0 EXPECT>=1]; scheme literal, regression guard [HEAD=0 EXPECT==0 @5f2f9de5 GUARD MUTATION: a hard-coded scheme and host typed into the access or limits Sections]; dark-variant or Blade view, regression guard [HEAD=0 EXPECT==0 @5f2f9de5 GUARD MUTATION: a custom Blade view or a dark-variant utility class for the facts Sections]; Retry-After in lang [HEAD=0 EXPECT>=1]; OAuth in lang [HEAD=0 EXPECT>=1]; gatherMiddleware in test [HEAD=0 EXPECT>=1]; kokpit.api.rate_limit in test [HEAD=0 EXPECT>=1]; partnerFor in test [HEAD=0 EXPECT>=1] -->
  </verify>
  <done>The modal lists exactly the MCP abilities with their labels and descriptions (kept equal to the /mcp ability gate by a test), the access rules, the per-token limits read from config at render time, and the 401/403/429/tool-error answers in Czech; a Partner cannot mount the guide; routes/ai.php is unchanged; the gates pass in the worktree and the tests pass after the merge.</done>
</task>

</tasks>

<threat_model>
## Trust Boundaries

| Boundary | Description |
|----------|-------------|
| Admin panel page -> modal HTML | Server-rendered guide content reaches the Admin's browser; the page is Admin-only (canAccess on mount and every hydrate) |
| Repository -> public AGPL code | Every literal in code, tests and planning is public; no host, token or instance value may be committed |
| Guide text -> Admin's AI client configuration | The Admin copies the command or config into a client; wrong or invented facts would mislead the setup |

## STRIDE Threat Register

| Threat ID | Category | Component | Severity | Disposition | Mitigation Plan |
|-----------|----------|-----------|----------|-------------|-----------------|
| T-261202-sgz-01 | Information disclosure | McpConnectionGuideAction snippets | high | mitigate | The modal never reads a token: the CLI uses the placeholder VAS_TOKEN and the JSON the variable reference KOKPIT_MCP_TOKEN; tests assert neither snippet contains the Sanctum separator and that an existing token's secret is absent from the modal HTML |
| T-261202-sgz-02 | Information disclosure | Hard-coded host in git | medium | mitigate | The URL is url('mcp') at runtime; a grep gate forbids any scheme literal in the class; tests force a fictional example.com root; check-sensitive and gitleaks run on every touched file (gitleaks checked clean for both snippet shapes during planning) |
| T-261202-sgz-03 | Elevation of privilege | mcpGuide action on the token page | medium | mitigate | The page stays Admin-only through Filament's mount and hydrate access checks; a test mounts the page as the Admin, switches to a Partner and asserts mountAction('mcpGuide') is forbidden |
| T-261202-sgz-04 | Tampering | Copy button click expressions in the modal | medium | mitigate | Buttons are built only through CopyToClipboardAction (Js::from, no double quote); the test parses the HTML like a browser and asserts ClickHandlerHtml::problems is empty and each button resolves to its own textarea |
| T-261202-sgz-05 | Spoofing | Guide facts drifting from enforcement | low | mitigate | Abilities come from ApiAbility::mcp() with a test that keeps them equal to the /mcp ability gate; limits are read from the same config keys as the limiters at render time; every other statement maps to a code fact listed in the plan interfaces |
| T-261202-sgz-SC | Tampering | npm/pip/cargo/composer installs | high | accept | No package is installed or upgraded by this plan |
</threat_model>

<verification>
In the worktree (cheap checks only, no migrations, no DB, no vendor):
- `php -l` on every touched PHP file passes.
- All grep gates of the three tasks hold; `scripts/check-sensitive.sh` is clean on the touched files; every commit passed the lefthook hook without a bypass.
- `git diff --stat` against the branch base lists only the five files of `files_modified` (routes/ai.php untouched).

After the merge into the HEAD branch (final verdict, in DDEV):
- `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` (not `--parallel`), plus PHPStan and Pint as usual.
- Manual look in the browser in light and dark mode: the button sits between "Dokumentace API" and "Nový API token", the modal reads cleanly in both modes, and each copy button copies its own snippet.
</verification>

<success_criteria>
- The API token screen has a gray "Připojení přes MCP" header button next to "Dokumentace API" that opens an informational, close-only modal; no new page or route exists.
- The modal shows the runtime MCP URL, a verified Claude Code command and a verified .mcp.json config with a placeholder token, each copyable on its own.
- Every stated fact (who may connect, bearer header, no OAuth, the four MCP abilities, tool filtering, unavailable articles, per-token limits from config shared with REST, 401/403/429, Czech tool errors) is backed by code and guarded by tests where it can drift.
- All UI text is Czech via kokpit.api_tokens translation keys; the modal relies only on Filament components, so light and dark mode work without a custom build.
- Tests in tests/Feature/Api/McpConnectionGuideTest.php cover the button, modal, URL, snippets, copy pairing, facts, no-leak and Partner refusal, and pass after the merge.
</success_criteria>

<output>
Create `.planning/quick/261202-sgz-add-mcp-connection-setup-guide-modal-on-/261202-sgz-SUMMARY.md` when done
</output>

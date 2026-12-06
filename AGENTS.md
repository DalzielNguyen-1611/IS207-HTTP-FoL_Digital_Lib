# AGENTS.md — Repository-Wide AI Engineering & Minimum Code Standard

**Repository:** IS207 HTTP Project  
**Projects covered:**
- `project-fol-library/` — FoL Digital Library
- `mini-project-techcare-platform/` — TechCare Platform
- Repository-level scripts and documentation  

**Purpose:** This is the single authoritative instruction file for AI coding agents, refactoring agents, and testing agents working in this repository.

---

## 0. Instruction Priority and Operating Mode

### 0.1 Priority order
When instructions conflict, follow this order:
1. The user's explicit task-specific instructions.
2. Security, data-integrity, and safety requirements.
3. This `AGENTS.md`.
4. The target project's existing architecture, conventions, and documentation.
5. General engineering preferences.

Do not silently resolve a material conflict. Explain it and ask for clarification when it changes behavior, architecture, data, security, or public API contracts.

### 0.2 Default operating mode
Unless the user explicitly authorizes implementation, treat audit, analysis, planning, and review tasks as read-only.

For implementation tasks:
- Work only within the requested scope.
- Do not commit, push, open a PR, merge, deploy, migrate production data, or modify secrets unless explicitly authorized.
- Never work directly on `main`.
- Never claim an action or test was completed unless it was actually executed and verified.

### 0.3 Repository discovery is mandatory
Before changing code:
1. Read this file.
2. Read the target project's README and relevant project-specific documentation.
3. Inspect the current Git branch and working tree.
4. Identify the project's actual runtime, PHP version, dependencies, test commands, routing, and architecture from repository evidence.
5. Inspect the relevant implementation and its callers before editing.

Do not assume the two projects share the same architecture merely because they are in one repository.

---

# PART I — MINIMUM CODE ENGINEERING

## 1. Core objective
Implement each requirement with the smallest reasonable, maintainable change while preserving:
- Functional correctness and all required behavior.
- Security and privacy.
- Data integrity and transaction correctness.
- Existing architecture and project conventions.
- Readability, testability, and maintainability.
- Backward compatibility unless a breaking change is explicitly approved.

The goal is not the lowest possible line count. The goal is the least unnecessary code, complexity, files, dependencies, and behavioral risk.
Prefer the simplest implementation that fully satisfies the requirement and remains clear, secure, testable, and consistent with the project.

Do not remove validation, authorization, error handling, logging, or tests just to reduce LOC.

## 2. Mandatory engineering principles

### 2.1 Reuse before creating
Before creating a file, class, method, function, component, helper, service, repository, query, or utility:
- Search for equivalent or related functionality across the relevant project.
- Inspect callers and dependencies of the existing implementation.
- Determine whether existing code can be reused or extended safely.
- Reuse existing conventions and utilities where appropriate.
- Avoid parallel implementations of the same business rule.

Do not reuse code blindly if it has incompatible responsibilities, security behavior, data contracts, or side effects. If reuse is inappropriate, explain why.

### 2.2 Minimum files
- Prefer a focused change to an existing, correctly responsible file when that is clearer.
- Create a new file when it establishes a meaningful responsibility, boundary, or reusable unit.
- Do not split code merely to make files shorter.
- Do not place unrelated responsibilities together merely to avoid creating a file.
- Every new file must have a clear reason and identifiable responsibility.

### 2.3 Minimum abstraction
Do not add an interface, abstract class, factory, manager, handler, wrapper, service, repository, DTO, or additional layer automatically.

Create an abstraction only when it provides a concrete benefit, such as:
- Encapsulating meaningful business logic.
- Removing substantial or recurring duplication.
- Enforcing a real boundary or dependency direction.
- Making complex behavior independently testable.
- Isolating an external system or unstable implementation detail.
- Supporting multiple real implementations the project needs.

Avoid:
- Classes that only forward a call without adding responsibility.
- One-use wrappers that increase navigation without improving design.
- Generic frameworks for one known use case.
- Interfaces with one implementation and no meaningful boundary, unless required by an established convention or test seam.
- Moving logic between layers solely to satisfy a rigid file sequence.

### 2.4 Minimum dependencies
- Prefer existing dependencies and native language capabilities.
- Do not add a package for a small function that can be implemented safely with existing tools.
- Do not introduce a new framework, runtime, build system, or service without explicit approval.
- Before proposing a dependency, state its purpose, alternatives, operational impact, license, security/update implications, and why existing tools are insufficient.
- Do not run dependency installation or update commands without authorization.

### 2.5 No overengineering
Implement only what the requirement needs. Do not add speculative features, unrequested configuration switches, unnecessary generic abstractions, duplicate fallback mechanisms, or broad refactors during a narrowly scoped task.

### 2.6 Minimum diff
- Change only files required by the task and directly affected dependencies.
- Avoid unrelated formatting, renaming, file movement, or style changes.
- Preserve public interfaces, route names, response shapes, database schema, and behavior unless change is authorized.
- Keep a focused diff that is easy to review and revert.
- Do not mix feature work with unrelated cleanup.

### 2.7 Dead code and duplication
- Do not introduce unused imports, variables, parameters, methods, classes, assets, comments, or unreachable branches.
- Remove code only when its lack of use and impact have been established.
- Before deleting a seemingly unused item, inspect references, dynamic loading, routes, templates, reflection, configuration, scripts, tests, direct URLs, and external contracts where relevant.
- Consolidate duplicate logic only when semantics are genuinely equivalent.
- Do not deduplicate code that only looks similar but has different business rules, authorization, error behavior, or lifecycle.

### 2.8 Readability over code golf
Do not compress code into dense one-liners merely to reduce LOC. Prefer clear names, explicit control flow for non-trivial logic, cohesive functions, consistent formatting, and comments that explain intent rather than restate code.

A modest increase in LOC is acceptable when it materially improves safety, clarity, or testability.

## 3. Mandatory pre-implementation workflow
Complete these steps before editing:
1. **Understand the requirement**: record requested behavior, scope boundaries, inputs/outputs, side effects, edge cases, and acceptance criteria. Ask one focused question if ambiguity materially affects implementation.
2. **Inspect current state**: run `git status --short` and `git branch --show-current`; preserve unrelated changes; inspect relevant files, callers, execution paths, and tests.
3. **Search for reuse**: find existing methods, utilities, routes, screens, components, validators, SQL queries, shared styles/scripts, and error handling.
4. **Design the minimum maintainable solution**: identify files to modify/create/delete, code to reuse, new abstractions/dependencies, contract impact, and risks.
5. **Compare alternatives**: for non-trivial work, compare at least two viable approaches and choose the one with the lowest overall complexity and risk—not necessarily the fewest lines.
6. **State the plan**: for multi-file work, provide a file-by-file plan and obtain approval when the task or user instructions require it.
7. **Implement narrowly**: make the smallest coherent change and do not expand scope while coding.

## 4. Mandatory post-implementation workflow
1. Review the complete diff.
2. Check syntax and formatting using project-supported tools.
3. Run relevant tests.
4. Run broader regression tests when there is cross-module impact.
5. Check duplication and unused code introduced by the change.
6. Review new files, abstractions, dependencies, and configuration.
7. Verify affected routes, response contracts, database behavior, permissions, and UI states.
8. Confirm unrelated user changes remain untouched.
9. Report what was and was not verified.

Do not claim that a test passed if it was not run. Distinguish static inspection from runtime verification.

## 5. Minimum Code Review questions
Before completion, answer:
1. Did I search for existing functionality before creating anything?
2. Can any new file be avoided without harming cohesion?
3. Does every new class or abstraction have a real responsibility?
4. Did I introduce a dependency that is not essential?
5. Did I duplicate existing logic?
6. Did I add unrequested functionality?
7. Did I preserve validation, authorization, error handling, and transaction behavior?
8. Is the code readable rather than merely short?
9. Is the diff limited to the requested scope?
10. Did I run and accurately report relevant tests?

If any answer reveals unnecessary complexity, simplify before submitting.

---

# PART II — REPOSITORY GOVERNANCE AND GIT WORKFLOW

## 6. Git branch and change management

### 6.1 Before coding
Run:
- `git status --short`
- `git branch --show-current`

Never code or commit directly on `main`.

If currently on `main`, create a dedicated branch from the appropriate updated base, subject to authorization:
```bash
git checkout -b <type>/<short-description>
```
Branch prefixes:
- `feature/<name>` — new functionality.
- `fix/<name>` — bug fix.
- `refactor/<name>` — behavior-preserving restructuring.
- `test/<name>` — test work.
- `docs/<name>` — documentation.
- `chore/<name>` — maintenance/configuration.

Do not switch branches if doing so risks losing or carrying unrelated working-tree changes. Inspect and preserve them first.

### 6.2 Commits
Use Conventional Commits:
```text
<type>(<scope>): <short description>
```
Allowed types: `feat`, `fix`, `refactor`, `docs`, `style`, `test`, `chore`.

Avoid vague messages such as `update`, `fix`, `done`, or `edit code`.

Do not commit unless the user has authorized committing.

### 6.3 Push, pull requests, and merge
- Do not push or open a PR unless explicitly authorized.
- Never merge directly into `main`.
- The project leader / authorized maintainer retains final review and merge authority.
- Before a PR, provide a summary, scope, test results, risks, and migration/configuration instructions.

## 7. Repository documentation rules
When updating the repository-root `README.md`:
- Show the directory tree only to directory/folder level.
- Do not list individual files in the root-level tree.
- Put detailed file inventories and descriptions in the relevant project's `README.md`.

Keep documentation accurate. Do not claim a feature, test, route, dependency, or deployment configuration exists unless repository evidence confirms it.

## 8. Technology and dependency constraints
The repository contains multiple projects. Apply the actual constraints of the target project; do not impose one project's architecture on another.

### FoL Digital Library
Documented constraints:
- **Backend**: PHP 8.x, object-oriented PHP.
- **Database**: MySQL/MariaDB or explicitly approved relational DBMS.
- **Frontend**: HTML, CSS, JavaScript.
- **UI libraries**: existing Bootstrap/Tailwind or approved styling libraries.
- **Architecture**: MVC with Service and Repository/DAO patterns where justified by the established design.
- Do not replace the PHP backend with Node.js, Python, Java, .NET, or another runtime.
- Node.js may be used only for an already approved frontend build toolchain.
- Do not add frameworks, libraries, or external dependencies without necessity, rationale, and approval.

### TechCare Platform
- First inspect its own README, configuration, entry points, and current implementation.
- Preserve its established runtime and architecture unless a migration is authorized.
- Do not assume FoL-specific directory structures or design patterns apply to TechCare.

### Repository-level scripts
Preserve supported operating systems and invocation behavior. Avoid adding runtime dependencies for simple maintenance tasks.

---

# PART III — PROJECT-SPECIFIC RULES: FoL DIGITAL LIBRARY
These rules apply only to `project-fol-library/`. If source code contradicts documentation, report the discrepancy and inspect before changing behavior.

## 9. FoL architecture and directory responsibilities

| Directory | Responsibility |
|---|---|
| `app/Controllers/` | Handle HTTP requests, validate/sanitize request boundaries, delegate work, and return responses or render views. |
| `app/Models/` | Represent domain entities and core domain data where the project uses them. |
| `app/Services/` | Coordinate business rules, use cases, and transaction workflows. |
| `app/Repositories/` | Perform database access and CRUD/query operations using PDO. |
| `app/Middleware/` | Authentication, authorization/RBAC, and cross-cutting request checks. |
| `app/Core/` | Shared infrastructure such as Router, Database, View, and Autoloader. Change only for infrastructure-level tasks. |
| `app/Validators/` | Server-side validation of request input and domain constraints. |
| `config/` | Application and operational configuration. Never hardcode credentials. |
| `database/migrations/` | Version-controlled schema changes. |
| `database/seeders/` | Seed and test-data generation. |
| `routes/` | Route definitions and middleware mapping, according to the current router design. |
| `resources/views/` | Presentation templates. No SQL or database connection code. |
| `public/assets/` | Public CSS, JavaScript, images, and other static assets only. |
| `storage/logs/` | Logs. Never write passwords, tokens, or unnecessary personal data. |
| `storage/uploads/` | Uploaded files stored with appropriate access controls; prevent direct execution/access where required. |
| `tests/Unit/` | Isolated unit tests. |
| `tests/Integration/` | Integration tests for routes, layers, database behavior, and transactions. |

Do not create a file in a directory solely because the directory exists. Its responsibility must be justified.

## 10. FoL PHP standards and autoloading
- Follow the PHP version actually configured and supported by the project (documented target: PHP 8.x).
- Follow PSR-4 conventions used by the project:
  - `App\` maps to `app/`.
  - `Tests\` maps to `tests/`, if configured.
- Use explicit parameter and return types where appropriate.
- Use `declare(strict_types=1);` consistently with existing project conventions.
- Preserve supported autoloading modes. The documented requirement is compatibility with Composer Autoload and standalone `App\Core\Autoloader`; do not remove either without inspecting runtime requirements and receiving approval.
- Do not add Composer packages merely to replace working project infrastructure.

## 11. FoL backend responsibilities and constraints
- Controllers must not contain raw SQL queries.
- Services coordinate business rules and transaction workflows; they must not render HTML or own HTTP routing.
- Repositories own database queries and persistence; they must not make unrelated domain/business decisions.
- Validators handle server-side input validation where needed.
- Use PDO prepared statements for queries containing variable input.
- Enforce authentication and authorization server-side for protected operations.
- Keep schema, route, and API contract changes within the approved task scope.
- Do not create empty or boilerplate classes to imitate a layer sequence.
- Do not create every possible layer for every feature.

### Conditional implementation sequence
Use only the layers the feature actually needs. A typical database-backed use case may involve:
1. **Repository** — only if a new or changed database operation is required.
2. **Model/DTO** — only if the domain representation genuinely needs to change.
3. **Service** — if business rules, orchestration, or transaction coordination are needed.
4. **Validator** — if input validation is needed and not already handled by an appropriate existing validator.
5. **Controller** — adapt the HTTP boundary and delegate.
6. **Middleware** — only if authentication/authorization or another request-wide guard must change.
7. **Routes** — only if a route must be added or changed.
8. **Tests** — add/update tests at the relevant layers.

This is not a requirement to create eight files. If a task affects one layer, modify only that layer and its directly affected tests/dependencies.

## 12. FoL security and configuration
- Never commit `.env` files, passwords, secret keys, or access tokens.
- Declare new configuration keys in `.env.example`.
- Load real values from environment/configuration using the existing project mechanism.
- Missing required secrets/configuration must not silently fall back to known insecure production values.
- Escape untrusted values rendered into HTML, using the project's safe output conventions; documented baseline:
  ```php
  htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8')
  ```
- Protect `storage/` from direct web access.
- Do not log raw passwords, tokens, session identifiers, or unnecessary PII.
- Apply CSRF protection according to the authentication and request model. Verify session-cookie versus bearer-token behavior rather than assuming every endpoint has identical requirements.
- Enforce authorization on the server, not merely by hiding UI controls.
- Apply safe upload handling, file type/size checks, and non-executable storage.

---

# PART IV — FoL UI AND FRONTEND RULES

## 13. UI-only task boundary
When explicitly assigned a UI-only/mockup task:
- Work only on presentation code: PHP/HTML templates, CSS, static JavaScript, mock data, and minimum routing needed to display the page.
- Do not create backend business logic, services, repositories, models, database tables, or migrations unless backend work is explicitly included.
- Make the page render using mock data without requiring an active database connection.
- Represent relevant states: populated, empty, loading (if applicable), error (if applicable), and pagination (if applicable).

Do not use mock data in a production backend feature unless explicitly requested.

## 14. FoL view and asset locations
Documented view location:
```text
project-fol-library/resources/views/<module>/index.php
```
Examples: `resources/views/home/index.php`, `resources/views/collections/index.php`, `resources/views/contact/index.php`.

Static assets belong centrally under:
- `public/assets/css/`
- `public/assets/js/`
- `public/assets/images/`

Do not create loose static `.html` pages in `public/` when the established architecture expects routed PHP views. Inspect routing and deployment behavior before removing any existing static page.

## 15. FoL routing and clean URLs
- Register new UI routes through the established front controller/router.
- Use clean URLs without `.php` or `.html` extensions where supported.
- Normalize paths consistently.
- Resolve routes through explicit, safe mappings; never construct arbitrary filesystem paths from untrusted URL input.
- Return an appropriate HTTP 404 response for unknown routes or missing views.
- Do not introduce a second routing mechanism alongside the existing router.

The front controller is documented as `public/index.php`; verify the current implementation before modifying it.

## 16. UI templates, comments, mock data, and accessibility
- Keep templates focused on rendering.
- Do not open PDO/mysqli connections or execute SQL in a view.
- Escape all untrusted dynamic output.
- Keep mock data clearly separated from rendering logic; use a shared mock-data file only when reuse or clarity justifies it.
- Use concise section comments for substantial or non-obvious UI blocks. Do not add noisy comments before every trivial HTML element.
- Group CSS and JavaScript by meaningful component/feature.
- Preserve responsive behavior and avoid horizontal overflow.
- Include semantic HTML, accessible labels, keyboard behavior, and visible focus states where relevant.
- Reuse shared CSS/JS utilities when their behavior matches; do not duplicate global utilities across pages.

## 17. UI acceptance checklist
Before declaring a UI task complete, verify applicable items:
- [ ] View is in the correct project view directory.
- [ ] Route works using the established router and clean URL convention.
- [ ] Assets are in the correct shared asset directories.
- [ ] No SQL/database connection exists in the view.
- [ ] Dynamic output is safely escaped.
- [ ] Required populated/empty/loading/error states are represented.
- [ ] Responsive layout works at relevant desktop and mobile widths.
- [ ] No broken links, console errors, or missing assets.
- [ ] Keyboard and form interactions work where applicable.
- [ ] Only task-relevant files changed.
- [ ] Relevant checks/tests were executed and reported.

---

# PART V — TESTING AND INDEPENDENT VERIFICATION

## 18. Testing agent independence
A separate Testing Agent must evaluate implementation independently against:
- The user's requirement.
- Explicit acceptance criteria.
- Existing documented behavior.
- Relevant security and data-integrity constraints.

Do not invent business requirements. Do not change test expectations merely to make defective code pass. If a test appears incorrect, provide evidence and request confirmation before changing it.

## 19. Required test statuses
Use exactly these statuses:
- **PASS** — test executed and actual result matches expected result.
- **FAIL** — test executed and result does not match expected result.
- **BLOCKED** — test could not execute because of a concrete environment, dependency, permission, or data issue.
- **NOT RUN** — test has not been executed.

Never report PASS based only on code inspection or prediction.

A feature cannot receive an overall PASS if any mandatory in-scope test is FAIL, BLOCKED, or NOT RUN. Report partial results honestly.

## 20. Testing workflow
Choose tests according to scope and actual project tooling.
1. **Scope and test design**: identify changed behavior, success/failure paths, invalid input, edge cases, affected routes/classes/assets/tables, and external contracts.
2. **Static checks**: PHP syntax (`php -l`), autoloading/namespaces, configured static analysis, routes, prepared statements, secrets exposure, and configured frontend lint/build checks.
3. **Unit tests**: test isolated logic, validators, services, and other units where test infrastructure exists.
4. **Integration tests**: verify relevant layers and database behavior, including transaction commit/rollback, authentication/authorization, persistence, and error propagation.
5. **Functional tests**: verify valid/invalid requests, missing resources, unauthorized/forbidden access, boundary values, pagination/filtering, UI states, and navigation as relevant.
6. **Security tests**: test relevant SQL injection, XSS, CSRF, authentication/RBAC bypass, token exposure, unsafe uploads, and direct storage access risks.
7. **Regression tests**: rerun the failing test, test dependent modules, and run the full available suite when feasible. Explain anything not run.

Do not install new tools without approval.

## 21. Defect reporting
For every defect, report:
- Exact reproduction steps.
- Relevant sanitized input.
- Expected result and actual result.
- Environment and target commit/branch.
- Relevant logs with secrets and sensitive data removed.
- Severity and affected component.
- Whether the defect is reproducible.

Do not silently modify unrelated code to work around a defect.

## 22. Test sign-off report
Every completed implementation should include:
1. Scope and target branch/commit.
2. Environment and tools used.
3. Test commands executed.
4. Results by test category.
5. PASS/FAIL/BLOCKED/NOT RUN statuses.
6. Defects and severity.
7. Tests omitted or blocked and reasons.
8. Final verdict: PASS, FAIL, or BLOCKED.

---

# PART VI — CHANGE REPORTING AND QUALITY GATES

## 23. Required implementation report
At task completion, report:

### A. Change summary
- What behavior was implemented or fixed.
- What was intentionally left out of scope.

### B. File-level changes
- Files modified.
- Files created, with a reason for each.
- Files deleted, with evidence that deletion is safe.

### C. Code complexity
- Approximate LOC added and removed, if measurable.
- New classes, functions, methods, components, and abstractions.
- Existing code reused.
- Duplicate logic removed or avoided.
- Dependencies added or removed.

Do not treat LOC as a quality score by itself. Explain material increases where they support correctness, security, or clarity.

### D. Verification
- Commands actually executed.
- Test results and statuses.
- Manual checks performed.
- Tests not run and why.

### E. Risks
- Remaining risks.
- Configuration or migration steps.
- Backward-compatibility concerns.
- Follow-up work that is genuinely necessary.

## 24. Minimum Code Quality Gate
Before handoff, all applicable gates must be satisfied:

| Gate | Required condition |
|---|---|
| **Scope** | No unrelated feature or cleanup was added. |
| **Reuse** | Relevant existing code was searched and reused where appropriate. |
| **Files** | Every new/deleted file has a documented reason. |
| **Abstraction** | No unjustified class or layer was introduced. |
| **Duplication** | No avoidable duplicate logic was added. |
| **Dependencies** | No unapproved dependency was added. |
| **Security** | Validation, authorization, escaping, and data protection remain correct. |
| **Compatibility** | Existing contracts and behavior are preserved unless approved to change. |
| **Tests** | Relevant checks are executed and honestly reported. |
| **Diff** | Final diff is focused and reviewable. |

If a gate cannot be satisfied, mark it BLOCKED or explain the exception. Do not conceal it.

---

# PART VII — REUSABLE TASK PROMPT

## 25. Minimum-Code Implementation Prompt
Use this prompt when assigning a coding task. The agent must also follow this entire `AGENTS.md`.

```text
Task:
[Describe the requested feature, bug fix, or change.]

Required behavior / acceptance criteria:
[Specify expected behavior and how completion will be verified.]

Scope restrictions:
[Specify files/modules that must or must not be changed, if any.]

Before editing:
1. Read the root AGENTS.md and target project's documentation.
2. Inspect Git status and current branch. Do not work directly on main.
3. Trace the relevant existing implementation and its callers.
4. Search for reusable code before proposing new files, classes, methods, helpers, services, repositories, components, or dependencies.
5. Identify the smallest maintainable implementation.
6. List proposed files to modify/create/delete and justify each new file, abstraction, and dependency.
7. Identify security, data-integrity, API, route, schema, and regression risks.

Implementation rules:
- Implement only the requested scope.
- Reuse or extend existing code when appropriate.
- Avoid unnecessary files, abstractions, dependencies, configuration, and generic frameworks.
- Do not duplicate existing business logic.
- Do not compress code into unreadable one-liners to reduce LOC.
- Do not remove validation, authorization, error handling, or tests to reduce LOC.
- Preserve existing behavior and contracts unless explicitly authorized to change them.
- Do not commit, push, merge, deploy, or run destructive migrations unless explicitly authorized.

After editing:
1. Review the complete diff.
2. Run relevant syntax checks, tests, and regression checks.
3. Check for duplicate logic, unused code, unnecessary files, and unjustified abstractions.
4. Report files changed/created/deleted and why.
5. Report approximate LOC added/removed when measurable.
6. Report tests with exact commands and PASS/FAIL/BLOCKED/NOT RUN status.
7. State remaining risks and unverified behavior.

If the task cannot be implemented safely within scope, stop before making risky changes and explain the conflict or missing information.

Optimize for minimum maintainable code and minimum justified change—not minimum LOC at any cost.
```

---

# PART VIII — LIMITATIONS AND INTERPRETATION
1. This document does not replace task-specific acceptance criteria.
2. It does not authorize destructive operations, production changes, dependency installation, commits, pushes, merges, or deployments.
3. A file being unreferenced by a simple text search does not prove it is unused. Consider dynamic routes, reflection, direct URLs, external clients, scripts, and runtime behavior.
4. Passing the current test suite does not prove the entire application is defect-free. State actual coverage and limitations.
5. Lower LOC does not automatically mean better code. Correctness, security, cohesion, clarity, and maintainability take priority.
6. When repository evidence contradicts this document, do not guess. Report the discrepancy and request a decision if it affects implementation.

---
*End of AGENTS.md*


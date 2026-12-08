# Taking over a large modular Symfony monolith: my first two weeks

**Principle:** understand before changing. In the first two weeks my goal is to become safe and useful, not to rewrite anything. The system works and makes money today; my first job is not to break it.

## Week 1: understand the system and the business

**Day 1–2: get it running and map it**
- Run the project locally from the README. Every gap I hit (missing env var, undocumented step) gets fixed in the README straight away, which is my first contribution.
- Map the ~50 packages: what each owns, who depends on whom (`composer depends`, a dependency graph, or Deptrac if it is set up). I want to know which 5–10 packages carry the core flows (orders, stock, payments, fulfilment) and which are peripheral.
- Read the existing documentation and architecture decisions, and look at the Git history: which packages change most often, and which have not been touched in years.

**Day 2–3: talk to people**
- The developers who built it: what scares them, what is fragile, what they would fix with more time.
- Product and operations: which flows matter most to the business and what breaks most often for them. Their pain points tell me where to look first.

**Day 3–5: check the safety net**
- **Tests and CI:** what runs on each commit, how long it takes, and how much of the critical flows is covered.
- **Deployments:** how a change reaches production, how a rollback works, and how often releases happen.
- **Observability:** error tracking, logs, alerts and dashboards. Would we notice within minutes if checkout or stock sync broke?
- **Data:** backups exist and a restore has actually been tested.
- **Health:** PHP and Symfony versions, `composer audit` for known vulnerabilities, and PHPStan at a low level to get a baseline.

## Week 2: start contributing safely

- **Ship small, real changes:** two or three low-risk bug fixes or improvements, each going through the full process (review, CI, deploy). This teaches me the workflow end to end and builds trust with the team.
- **Write a short risk register:** for example outdated dependencies, critical flows without tests, packages only one person understands, missing alerts. For each: impact, likelihood and a proposed fix.
- **Propose a prioritised plan for the next 1–3 months:** quick wins first (missing alerts, tests around the most critical flow), then larger items (upgrades, splitting tangled packages), agreed with the team and the business rather than imposed.

## What I deliberately avoid

- No large refactors or rewrites before I understand why the code is the way it is.
- No changes to critical flows without tests around them first.
- No judgment of past decisions: most "strange" code has a business reason I do not know yet.

## Outcome after two weeks

I can run, test and deploy the system; I know where the critical flows and the biggest risks are; I have shipped real changes; and the team and I agree on a concrete plan for what to improve next.

# سجل اعتماد معايير Maatify

هذا الملف هو **Local Resolver Record** لاعتماد المعايير المكتمل في هذا المستودع. لا يمثل Standard أو Profile منسوخًا من upstream، ولا يعيد كتابة القواعد الهندسية المملوكة للملفات المثبتة.

## Adoption Record

- **Overall Resolution Status:** `VALID`
- **Adoption Model:** Selective Pinned Adoption
- **Upstream Repository:** `https://github.com/Maatify-ltd/php-engineering-standards.git`
- **Adoption Commit:** `00b71f00231aaaca820703f40e429093cfebee2c`
- **Adoption Date:** `2026-12-23`
- **Artifact facts:** المستودع `Maatify/php-event-logging` هو root لمكتبة Composer مستقلة قابلة لإعادة الاستخدام (`maatify/php-event-logging`، namespace `Maatify\EventLogging\`)، تملك persistence من نوع MySQL/PDO وschemas وPHP source واختبارات ووثائق دائمة.

## Pinned Adoption Control Set

الملفات التالية منسوخة من الـ exact Adoption Commit دون تعديل محتواها. لا توجد Profile manifests موروثة، لأن كلا الـ Profiles يعلن `Extends: None`.

- [`standards/STANDARDS_ADOPTION_STANDARD_AR.md`](standards/STANDARDS_ADOPTION_STANDARD_AR.md) — `std-standards-adoption` `5.1.0`
- [`standards/profiles/COMPOSER_PACKAGE_PROFILE.md`](standards/profiles/COMPOSER_PACKAGE_PROFILE.md) — `composer-package` `7.0.0`
- [`standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md`](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md) — `repository-governance` `4.0.0`

## Active Profiles

### Activation 1: `composer-package`

- **Profile Version:** `7.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`

### Activation 2: `repository-governance`

- **Profile Version:** `4.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`

## Resolved Applicable Standards Set

هذه هي المجموعة النهائية بعد Stage 1 (Structural / Transitive Resolution) ثم Stage 2 (Canonical Standard Applicability). كل الملفات مثبتة من الـ exact Adoption Commit نفسه.

| Standard ID | Version | Local path | Resolution provenance |
|---|---:|---|---|
| `std-package-building` | `7.3.0` | [PACKAGE_BUILDING_STANDARD.md](standards/packages/PACKAGE_BUILDING_STANDARD.md) | `composer-package @ /` — مكتبة Composer مستقلة؛ وتنطبق قواعد persistence المشروطة لأنها تملك MySQL/PDO |
| `std-composer-package` | `11.1.0` | [COMPOSER_PACKAGE_STANDARD.md](standards/packages/COMPOSER_PACKAGE_STANDARD.md) | `composer-package @ /` — المستودع هو root الحزمة المستقلة |
| `std-ci-workflow` | `10.3.0` | [CI_WORKFLOW_STANDARD.md](standards/packages/CI_WORKFLOW_STANDARD.md) | `composer-package @ /` — الحزمة تملك CI |
| `std-library-presentation` | `7.1.0` | [LIBRARY_PRESENTATION_STANDARD.md](standards/packages/LIBRARY_PRESENTATION_STANDARD.md) | `composer-package @ /` — عرض مكتبة مستقلة قابلة لإعادة الاستخدام |
| `std-testing` | `5.2.0` | [TESTING_STANDARD.md](standards/testing/TESTING_STANDARD.md) | `composer-package @ /` — الحزمة تملك اختباراتها |
| `std-php-source-documentation` | `1.0.0` | [PHP_SOURCE_DOCUMENTATION_STANDARD.md](standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md) | `composer-package @ /` — الحزمة تملك PHP source يُصان يدويًا |
| `std-php-coding-style` | `1.1.0` | [PHP_CODING_STYLE_STANDARD.md](standards/php/PHP_CODING_STYLE_STANDARD.md) | `composer-package @ /` — الحزمة تملك PHP source يُصان يدويًا |
| `std-documentation-lifecycle` | `3.1.1` | [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) | `composer-package @ /`، `repository-governance @ /` — المستودع يملك وثائق وحوكمة دائمة |
| `std-public-contract-evolution` | `1.2.0` | [PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md](standards/contracts/PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md) | `composer-package @ /`، `repository-governance @ /` — الحزمة متاحة فعليًا للعامة عبر Packagist كـ `dev-main`، بلا إصدار SemVer منشور تحت الهوية الحالية |
| `std-ai-collaboration-workflow` | `14.0.0` | [AI_COLLABORATION_WORKFLOW_AR.md](standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) | `repository-governance @ /` — حوكمة التعاون في المستودع |
| `std-github-phase-stack-workflow` | `5.1.0` | [GITHUB_PHASE_STACK_WORKFLOW_AR.md](standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md) | `repository-governance @ /` — دورة Phase وGitHub في المستودع |
| `std-decision-governance` | `1.1.0` | [DECISION_GOVERNANCE_STANDARD_AR.md](standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) | `repository-governance @ /` — المستودع خاضع لـ Maatify governance ويملك قرارات دائمة |

## Resolution Summary

لا تدخل External Provider Verification المجموعة النهائية، فقد استُبعدت canonical في Stage 2: الحزمة لا تملك أي عقد خاص بمزود خارجي. تسجيل عمليات التسليم في DeliveryOperations لا ينفذ عقد مزود.

## Explicit Additional Standards

`None`

## Explicit Exceptions/Overrides

`None`

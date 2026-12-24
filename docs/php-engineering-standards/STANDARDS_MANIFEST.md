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

## Pinned Operational Assets Set

| Kind | Upstream Path | Local Path | SHA-256 |
|---|---|---|---|
| `skill` | `.agents/skills/maatify-standards-context-lifecycle/SKILL.md` | `.agents/skills/maatify-standards-context-lifecycle/SKILL.md` | `3d6d2fa486bd1a568e219472d66a3cdfa527d38c23731a51cf5177be115a582c` |
| `skill` | `.agents/skills/maatify-engineering-execution/SKILL.md` | `.agents/skills/maatify-engineering-execution/SKILL.md` | `138ca28005a1a768b3d6389cf58ed1ee3079f43ff2adb4236eb6db30c2fe88e0` |
| `skill` | `.agents/skills/maatify-lead-engineering-review/SKILL.md` | `.agents/skills/maatify-lead-engineering-review/SKILL.md` | `b9656a02d8bb5ab50a08fade597ac87d65fca4c1d1e56ede6a8690dc9aa0d8e1` |
| `skill` | `.agents/skills/maatify-impact-analysis/SKILL.md` | `.agents/skills/maatify-impact-analysis/SKILL.md` | `082d32d14b258857070061ec14ac4a38c7d19b94da917c63ee390a9b8e4e322b` |
| `skill` | `.agents/skills/maatify-contract-verification/SKILL.md` | `.agents/skills/maatify-contract-verification/SKILL.md` | `6f7b90059b85dbe17f8c69971e55bfa407b4107725aed2a4b45f8a186c14749f` |
| `skill` | `.agents/skills/maatify-testing-verification/SKILL.md` | `.agents/skills/maatify-testing-verification/SKILL.md` | `0ea05e3527bce426baf31835c792425ae5ff0d72048e3abec4160be333ecbd5d` |
| `skill` | `.agents/skills/maatify-documentation-verification/SKILL.md` | `.agents/skills/maatify-documentation-verification/SKILL.md` | `ce45de90a2fa4080d572c4ac4bcc684d3d72040f0c071e71d62473e1d67948e8` |
| `skill` | `.agents/skills/maatify-standards-adoption-upgrade/SKILL.md` | `.agents/skills/maatify-standards-adoption-upgrade/SKILL.md` | `f37db0afb3f5bfd6ccdb404084eb7c3042b0607a2e3ba05f642b697ebe85c299` |
| `skill` | `.agents/skills/maatify-package-development/SKILL.md` | `.agents/skills/maatify-package-development/SKILL.md` | `80b808197e3c7f95dfaa137f5d3240b11a1b129f54c96a6b89f8e0fc6b90edbf` |
| `skill` | `.agents/skills/maatify-release-publication/SKILL.md` | `.agents/skills/maatify-release-publication/SKILL.md` | `ea7f1d20fb0ad0879ed387398618cc811abd7e97382fa48718d7ad285c485c01` |
| `skill` | `.agents/skills/maatify-strict-release-acceptance/SKILL.md` | `.agents/skills/maatify-strict-release-acceptance/SKILL.md` | `5c14a650bf7babb708faee1206c0f1a57e60f10cefb1b62a370183a0ec6708e7` |
| `deterministic-helper` | `.agents/helpers/maatify-governance-context.php` | `.agents/helpers/maatify-governance-context.php` | `128884b90d195a1e593d1bea92e78f5686e99af55fea0bd4b89dce5731187697` |
| `provider-adapter` | `.claude/skills/maatify-standards-context-lifecycle/SKILL.md` | `.claude/skills/maatify-standards-context-lifecycle/SKILL.md` | `88cd008ffb0ec0d44e4498edd4a1b00b4f2e728c6247e6a3aae44839f051d2cf` |
| `provider-adapter` | `.claude/skills/maatify-engineering-execution/SKILL.md` | `.claude/skills/maatify-engineering-execution/SKILL.md` | `5124f1cd18c7f4d7effc51905552ea160e735d222cdea8c8ffc6bbf41e3925d9` |
| `provider-adapter` | `.claude/skills/maatify-lead-engineering-review/SKILL.md` | `.claude/skills/maatify-lead-engineering-review/SKILL.md` | `e1eec4ebc40f96d54ff5ca9f4c3580111c3e8e92d166b4fe03939ad440ff1a96` |
| `provider-adapter` | `.claude/skills/maatify-impact-analysis/SKILL.md` | `.claude/skills/maatify-impact-analysis/SKILL.md` | `421d0852b5c24edc2e0d0d708a6e3eed789e34812ec53e5e1f241f58b9053801` |
| `provider-adapter` | `.claude/skills/maatify-contract-verification/SKILL.md` | `.claude/skills/maatify-contract-verification/SKILL.md` | `bdb2354340537f972a6b7350adafcea702b3c02135abf1a9c060b454e65f79e5` |
| `provider-adapter` | `.claude/skills/maatify-testing-verification/SKILL.md` | `.claude/skills/maatify-testing-verification/SKILL.md` | `738e172f1e28d7a98a4c24b1c1ddada202a453e26af14f2b8d5822f6262ce87a` |
| `provider-adapter` | `.claude/skills/maatify-documentation-verification/SKILL.md` | `.claude/skills/maatify-documentation-verification/SKILL.md` | `cb2a300b75ee1c3b3a4db2bd89de6f8280794d1c2fe5909c8e717ea0beae6217` |
| `provider-adapter` | `.claude/skills/maatify-standards-adoption-upgrade/SKILL.md` | `.claude/skills/maatify-standards-adoption-upgrade/SKILL.md` | `7bac4536e1f99433df86fb3112134e91bea408229a5537d754f7aaa316910cdf` |
| `provider-adapter` | `.claude/skills/maatify-package-development/SKILL.md` | `.claude/skills/maatify-package-development/SKILL.md` | `b7faf76cf0ca329804ad57827e7bc1618a81d6139e86bd02c900c5b20dc8951b` |
| `provider-adapter` | `.claude/skills/maatify-release-publication/SKILL.md` | `.claude/skills/maatify-release-publication/SKILL.md` | `00171c6e755ac4ae47987858dafc7c155a4a0574676230c3db7c17de8c1815f5` |
| `provider-adapter` | `.claude/skills/maatify-strict-release-acceptance/SKILL.md` | `.claude/skills/maatify-strict-release-acceptance/SKILL.md` | `2b305b1215ed21aba83149d199e4f13c0d4859d958f9d9ad4d5b8c6a321d6597` |

## Resolution Summary

لا تدخل External Provider Verification المجموعة النهائية، فقد استُبعدت canonical في Stage 2: الحزمة لا تملك أي عقد خاص بمزود خارجي. تسجيل عمليات التسليم في DeliveryOperations لا ينفذ عقد مزود.

الـ Operational Assets منسوخة من الـ exact Adoption Commit نفسه دون تعديل، وليست Standards ولا تدخل في الحل. ملفات `.claude/skills/` تفتح الـ Skill المقابلة لها تحت `.agents/skills/`. لم تُثبَّت ثلاث Skills لأن موضوعها لا يخص هذه المكتبة: `maatify-external-provider-verification` و`maatify-host-module-integration` و`maatify-independent-base-development`.

## Explicit Additional Standards

`None`

## Explicit Exceptions/Overrides

`None`

---
slug: rbac-role-matrix
title: RBAC role matrix
kind: feature
domain: auth
status: active
summary: Role editor labels recent RBAC permissions; loyalty report access is enforced.
aliases: []
entry:
  - screen /admin/roles
files:
  - views/admin-user/roles.php
  - services/RbacPermissionPolicy.php
tests:
  - tests/Unit/Services/RbacPermissionPolicyTest.php
data: []
config: []
connections:
  - report-filters: ReportController::actionLoyalty and actionExport enforce the loyalty.report permission defined here.
hubs:
  - hub-role-navigation: sidebar entries stay gated by the permissions rendered in this matrix.
updated: 2026-12-07
---

# RBAC role matrix

## Summary

The admin role editor groups and describes every available permission, including loyalty, rewards, reports and the order board. Built-in presets are independent of saved role customizations. Customer permissions apply to both web and mobile. The loyalty report checks its own permission at the controller.

## Example use

http://localhost:8080/admin/roles

`vendor/bin/codecept run Unit --filter RbacPermissionPolicyTest`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| screen /admin/roles | `AdminUserController::actionRoles` | screen, user.assignRole | Renders the permission matrix. |
| screen /reports/loyalty | `ReportController::actionLoyalty` | screen, loyalty.report | Shared report action with an extra guard. |

## Chain

- entry: `views/admin-user/roles.php` reads permissions and roles from `authManager`.
- logic: `RbacPermissionPolicy` normalizes module index dependencies before saving.
- data: DbManager stores permissions and role children.
- presentation: permission groups, descriptions and role presets render in the matrix.
- config: no new config source; built-in permissions are seeded by migrations.

## Flow

1. The role editor loads every permission and built-in role from `authManager`.
2. `permissionModuleLabels` groups the new loyalty, reward and report modules.
3. `permissionDescriptions` explains each permission instead of showing its raw name.
4. `RbacPermissionPolicy` supplies built-in presets and index dependencies; a preset replaces that role's selections, and admin selects every permission.
5. Saving a role normalizes the selected permission names.
6. `ReportController::requireLoyaltyReportAccess` blocks direct loyalty report access without `loyalty.report`.

## Gotchas

- Admin already holds every permission; staff reward grants come from `m261127_130000_grant_staff_reward_permissions`.
- `reports.view` opens the shared report pages but does not imply `loyalty.report`.
- Permissions without an `.index` name rely on the module toggle, not `expandIndexPermission`.
- Update the built-in preset catalog when migrations change the intended default role grants; presets only select existing permissions and require saving.
- Customer-app requests require an assigned customer role and no staff/admin role; the shared API still uses assigned permissions for other clients.
- Descriptions in the view can improve labels without a migration; RBAC descriptions in the database remain raw names.

## Tests

The focused test checks the full built-in role grants across modules, dependency normalization, role-matrix labels and the loyalty report guard.

## Changelog

- 2026-12-07 (fix, local): customer app accepted staff accounts -> no role guard -> require customer role. Test: ApiCest::customerAppOnlyAcceptsCustomerAccounts
- 2026-12-02 (fix, local): defaults beyond cart were unverified -> partial preset tests -> check full role grants and clarify replacement. Test: RbacPermissionPolicyTest
- 2026-12-02 (fix, local): defaults followed edited roles -> presets used current children -> use stable grants and explain shared customer access. Test: RbacPermissionPolicyTest
- 2026-11-27 (feat, local): staff could not manage rewards -> reward.* permissions were admin-only -> granted staff index, view, create and update, not delete. Test: RewardRedemptionTest
- 2026-11-27 (fix, local): recent permissions showed raw names under `other` -> matrix lacked metadata -> added labels, descriptions and a loyalty report guard. Test: RbacPermissionPolicyTest

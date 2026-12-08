<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\RoleForm;
use app\models\User;
use app\services\RbacPermissionPolicy;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\rbac\Role;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\Response;

class AdminRoleController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['user.assignRole']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'create' => ['POST'],
                    'update' => ['POST'],
                    'update-permissions' => ['POST'],
                    'update-matrix' => ['POST'],
                    'delete' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex(): string
    {
        $this->layout = 'admin';

        return $this->renderRoles(new RoleForm());
    }

    public function actionCreate(): Response|string
    {
        $model = new RoleForm();
        if ($model->load($this->request->post()) && $model->validate()) {
            $auth = Yii::$app->authManager;
            $role = $auth->createRole($model->name);
            $role->description = $model->description;
            if (!$auth->add($role)) {
                $model->addError('name', 'The role could not be created. Please try again.');
                $this->layout = 'admin';

                return $this->renderRoles($model);
            }

            Yii::$app->session->setFlash('success', "Role '{$role->name}' was created.");
            $this->stampRole($role->name, true);

            return $this->redirect(['index']);
        }

        $this->layout = 'admin';

        return $this->renderRoles($model);
    }

    public function actionUpdate(string $name): Response
    {
        $newName = trim((string) $this->request->post('new_name'));
        $description = trim((string) $this->request->post('description'));
        $permissionNames = $this->request->post('permissions', []);
        $auth = Yii::$app->authManager;
        $role = $auth->getRole($name);

        if ($role === null) {
            throw new BadRequestHttpException('Role not found.');
        }
        if (!is_array($permissionNames)) {
            throw new BadRequestHttpException('Permissions are invalid.');
        }
        if (in_array($name, ['admin', 'staff', 'customer'], true) && $newName !== $name) {
            throw new BadRequestHttpException('Built-in role names cannot be changed.');
        }
        if ($newName !== $name && $auth->getRole($newName) !== null) {
            throw new BadRequestHttpException('Role name already exists.');
        }

        $permissionNames = $this->normalizePermissionNames($permissionNames);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($newName !== $name) {
                $role->name = $newName;
                $auth->remove($auth->getRole($name));
                $auth->add($role);
            }
            $role->description = $description;
            $auth->update($role->name, $role);

            $this->syncRolePermissions($role, $permissionNames);
            $this->stampRole($role->name);

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            throw $exception;
        }

        Yii::$app->session->setFlash('success', "Role '{$role->name}' was updated.");

        return $this->redirect(['index']);
    }

    public function actionDelete(string $name): Response
    {
        if (in_array($name, ['admin', 'staff', 'customer'], true)) {
            throw new BadRequestHttpException('Built-in roles cannot be deleted.');
        }

        $role = Yii::$app->authManager->getRole($name);
        if ($role !== null) {
            Yii::$app->authManager->remove($role);
        }

        Yii::$app->session->setFlash('success', "Role '{$name}' was deleted.");

        return $this->redirect(['index']);
    }

    public function actionUpdatePermissions(string $name): Response
    {
        $auth = Yii::$app->authManager;
        $role = $auth->getRole($name);
        $permissionNames = $this->request->post('permissions', []);

        if ($role === null || !is_array($permissionNames)) {
            throw new BadRequestHttpException('Role or permissions are invalid.');
        }

        $permissionNames = $this->normalizePermissionNames($permissionNames);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $this->syncRolePermissions($role, $permissionNames);
            $this->stampRole($name);
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            throw $exception;
        }

        Yii::$app->session->setFlash('success', "Permissions for '{$name}' were updated.");

        return $this->redirect(['index']);
    }

    public function actionUpdateMatrix(): Response
    {
        $auth = Yii::$app->authManager;
        $submittedPermissions = $this->request->post('permissions', []);
        $submittedDescriptions = $this->request->post('descriptions', []);

        if (!is_array($submittedPermissions) || !is_array($submittedDescriptions)) {
            throw new BadRequestHttpException('Role data is invalid.');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach ($auth->getRoles() as $name => $role) {
                $permissionNames = $submittedPermissions[$name] ?? [];
                if (!is_array($permissionNames)) {
                    throw new BadRequestHttpException("Permissions for '{$name}' are invalid.");
                }

                $permissionNames = $this->normalizePermissionNames($permissionNames);

                $currentPermissions = array_keys($auth->getChildren($name));
                sort($currentPermissions);
                $newPermissions = $permissionNames;
                sort($newPermissions);
                $changed = $currentPermissions !== $newPermissions;

                if (array_key_exists($name, $submittedDescriptions)) {
                    $description = trim((string) $submittedDescriptions[$name]);
                    $changed = $changed || $description !== (string) $role->description;
                    $role->description = $description;
                    $auth->update($name, $role);
                }

                $this->syncRolePermissions($role, $permissionNames);

                if ($changed) {
                    $this->stampRole((string) $name);
                }
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            throw $exception;
        }

        Yii::$app->session->setFlash('success', 'Roles were updated.');

        return $this->redirect(['index']);
    }

    /**
     * Validates the submitted permission names and returns them as a list.
     *
     * @param array $permissionNames the raw permission names from the request.
     * @return string[] the validated permission names.
     */
    private function normalizePermissionNames(array $permissionNames): array
    {
        $auth = Yii::$app->authManager;
        $permissionNames = array_values(array_filter(
            $permissionNames,
            static fn ($permissionName): bool => $permissionName !== '0',
        ));

        foreach ($permissionNames as $permissionName) {
            if (!is_string($permissionName)) {
                throw new BadRequestHttpException('Permission names must be strings.');
            }
            if ($auth->getPermission($permissionName) === null) {
                throw new BadRequestHttpException("Permission '{$permissionName}' does not exist.");
            }
        }

        return RbacPermissionPolicy::normalizeRolePermissions($permissionNames);
    }

    /**
     * Replaces the role's permissions with the given ones.
     *
     * @param Role $role the role to update.
     * @param string[] $permissionNames the validated permission names to assign.
     */
    private function syncRolePermissions(Role $role, array $permissionNames): void
    {
        $auth = Yii::$app->authManager;
        $auth->removeChildren($role);
        foreach ($permissionNames as $permissionName) {
            $permission = $auth->getPermission($permissionName);
            if (!$auth->addChild($role, $permission)) {
                throw new \RuntimeException("Could not assign permission '{$permissionName}'.");
            }
        }
    }

    /**
     * Records who created/updated a role. Yii's DbManager does not populate blame columns,
     * so auth_item is updated directly.
     *
     * @param string $name the role name.
     * @param bool $created true when the role is being created (also stamps created_by).
     */
    private function stampRole(string $name, bool $created = false): void
    {
        $columns = ['updated_by' => Yii::$app->user->id];
        if ($created) {
            $columns['created_by'] = Yii::$app->user->id;
        }

        Yii::$app->db->createCommand()
            ->update('{{%auth_item}}', $columns, ['name' => $name])
            ->execute();
    }

    private function renderRoles(RoleForm $roleForm): string
    {
        $auth = Yii::$app->authManager;
        $roles = $auth->getRoles();

        $roleUserIds = [];
        $userIds = [];
        foreach ($roles as $name => $role) {
            $ids = array_map('intval', $auth->getUserIdsByRole($name));
            $roleUserIds[$name] = $ids;
            $userIds = array_merge($userIds, $ids);
        }

        $usersById = [];
        if ($userIds !== []) {
            foreach (User::find()->where(['id' => array_unique($userIds)])->all() as $user) {
                $usersById[(int) $user->id] = ($user->full_name ?? '') !== ''
                    ? $user->full_name
                    : $user->username;
            }
        }

        $roleUsers = [];
        foreach ($roleUserIds as $name => $ids) {
            $roleUsers[$name] = array_values(array_filter(
                array_map(static fn (int $id): ?string => $usersById[$id] ?? null, $ids),
            ));
        }

        return $this->render('@app/views/admin-user/roles', [
            'roles' => $roles,
            'permissions' => $auth->getPermissions(),
            'roleForm' => $roleForm,
            'roleUsers' => $roleUsers,
        ]);
    }
}

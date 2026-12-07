<?php

declare(strict_types=1);

namespace app\controllers;

use app\services\Navigation;

use Yii;
use app\models\ApplicationSettings;
use app\models\ContactForm;
use app\models\LoginForm;
use app\models\RegisterForm;
use app\models\User;
use app\models\ChangePasswordForm;
use app\models\ProfileForm;
use app\models\DeactivateForm;
use app\models\Product;
use app\models\ProductSearch;
use app\services\FavoriteService;
use app\services\LoyaltyService;
use app\services\ProductReportService;
use app\services\RegistrationService;
use app\services\ReviewService;
use app\services\ShoppingCart;
use app\services\UserImageService;
use app\models\Category;
use yii\data\ActiveDataProvider;
use yii\web\Controller;
use yii\web\ErrorAction;
use yii\web\Response;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\captcha\CaptchaAction;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\base\Security;
use yii\mail\MailerInterface;
use yii\helpers\ArrayHelper;
use yii\web\UploadedFile;

class SiteController extends Controller
{
    private function getCurrentUser(): User
    {
        $user = Yii::$app->user->identity;

        if (!$user instanceof User) {
            throw new ForbiddenHttpException();
        }

        return $user;
    }

    /**
     * @return array<int, int>
     */
    private function favoriteIds(): array
    {
        return Yii::$app->user->isGuest ? [] : FavoriteService::ids((int) Yii::$app->user->id);
    }

    /**
     * @param list<Product> $products
     * @return list<int>
     */
    private function productIds(array $products): array
    {
        return array_map(static fn(Product $product): int => (int) $product->id, $products);
    }

    /** @return array<int, string> */
    private function menuCategories(): array
    {
        return ArrayHelper::map(
            Category::find()
                ->where(['status' => Category::STATUS_ACTIVE])
                ->andWhere(['id' => Product::find()->select('category_id')->where(['status' => Product::STATUS_ACTIVE])])
                ->orderBy(['name' => SORT_ASC])
                ->all(),
            'id',
            'name',
        );
    }

    public function __construct(
        mixed $id,
        mixed $module,
        private readonly MailerInterface $mailer,
        private readonly Security $security,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout', 'profile', 'change-password', 'deactivate', 'dashboard'],
                'rules' => [
                    [
                        'actions' => ['logout', 'profile', 'change-password', 'deactivate', 'dashboard'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['POST'],
                    'profile' => ['GET', 'POST'],
                    'change-password' => ['GET', 'POST'],
                    'deactivate' => ['GET', 'POST'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions(): array
    {
        return [
            'error' => [
                'class' => ErrorAction::class,
            ],
            'captcha' => [
                'class' => CaptchaAction::class,
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
                'transparent' => true,
            ],
        ];
    }

    /**
     * Displays homepage.
     *
     * @return string
     */
    public function actionIndex(): string
    {
        $featuredDataProvider = new ActiveDataProvider([
            'query' => Product::find()
                ->with(['categoryRecord', 'productIngredients.inventory'])
                ->where([
                    'status' => Product::STATUS_ACTIVE,
                    'is_featured' => true,
                ])
                ->orderBy(['name' => SORT_ASC])
                ->limit(8),
            'pagination' => false,
            'sort' => false,
        ]);
        $featuredProducts = $featuredDataProvider->getModels();
        $specialProducts = Product::find()
            ->with(['categoryRecord', 'productIngredients.inventory'])
            ->where([
                'status' => Product::STATUS_ACTIVE,
                'is_special' => true,
            ])
            ->orderBy(['name' => SORT_ASC])
            ->limit(8)
            ->all();

        return $this->render('index', [
            'featuredDataProvider' => $featuredDataProvider,
            'featuredProducts' => $featuredProducts,
            'specialProducts' => $specialProducts,
            'favoriteIds' => $this->favoriteIds(),
            'ratingSummaries' => ReviewService::summaries(array_values(array_unique(array_merge(
                $this->productIds($featuredProducts),
                $this->productIds($specialProducts),
            )))),
            'bestSellers' => (new ProductReportService())->bestSellers(5),
            'categories' => $this->menuCategories(),
        ]);
    }

    public function actionMenu(): string
    {
        $searchModel = new ProductSearch();
        $dataProvider = $searchModel->searchMenu($this->request->queryParams);

        return $this->render('menu', [
            'dataProvider' => $dataProvider,
            'categories' => $this->menuCategories(),
            'search' => $searchModel->q,
            'categoryId' => $searchModel->categoryId,
            'filters' => $searchModel->filters,
            'favoriteIds' => $this->favoriteIds(),
            'ratingSummaries' => ReviewService::summaries($this->productIds($dataProvider->getModels())),
            'bestSellers' => (new ProductReportService())->bestSellers(5),
        ]);
    }

    /**
     * Displays registration page.
     *
     * @return Response|string
     */
    public function actionRegister(): Response|string
    {
        $this->layout = 'auth';

        $model = new RegisterForm();

        if ($model->load($this->request->post())) {
            $model->imageFile = UploadedFile::getInstance($model, 'imageFile');
            if ($model->validate()) {
                $user = (new RegistrationService())->register($model);

            if (!$user->hasErrors()) {
                if (Yii::$app->user->login($user)) {
                    Yii::$app->session->setFlash(
                        'success',
                        'Your account was created and you are now logged in.',
                    );

                    return $this->redirect(['site/dashboard']);
                }

                Yii::error(
                    "Registration succeeded but login failed for user ID {$user->id}.",
                    __METHOD__,
                );
                Yii::$app->session->setFlash(
                    'error',
                    'Your account was created, but automatic login failed. Please log in.',
                );

                return $this->redirect(['site/login']);
            }

            Yii::error([
                'message' => 'Registration user save failed.',
                'errors' => $user->getErrors(),
            ], __METHOD__);

            $model->addError(
                'username',
                'We could not create your account. Check the submitted details and try again.',
            );
            }
        }

        return $this->render('registration', ['model' => $model]);
    }

    /**
     * Login action.
     *
     * @return Response|string
     */
    public function actionLogin(): Response|string
    {
        $this->layout = 'auth';

        if (!Yii::$app->user->isGuest) {
            return $this->redirect(['site/dashboard']);
        }

        $model = new LoginForm($this->security);

        if ($model->load($this->request->post()) && $model->login()) {
            (new ShoppingCart())->mergeSessionIntoAccount();

            return $this->redirect(['site/dashboard']);
        }

        $model->password = '';

        return $this->render('login', ['model' => $model]);
    }

    /**
     * Dashboard action
     * @return Response|string
     */
    public function actionDashboard(): Response|string
    {
        $this->layout = 'admin';

        if (Yii::$app->user->can('admin.access')) {
            return $this->redirect(Navigation::url(Navigation::ADMIN_DASHBOARD));
        }

        if (Yii::$app->user->can('staff.access')) {
            return $this->redirect(Navigation::url(Navigation::STAFF_DASHBOARD));
        }

        if (Yii::$app->user->can('customer.access')) {
            return $this->redirect(Navigation::url(Navigation::CUSTOMER_DASHBOARD));
        }

        Yii::$app->session->setFlash(
            'warning',
            'No dashboard is enabled for your account. Ask an administrator to assign your role and dashboard permission.',
        );

        return $this->redirect(Navigation::url(Navigation::HOME));
    }

    /**
     * Profile action
     *
     * @return Response|string
     */
    public function actionProfile(): Response|string
    {
        $this->layout = 'admin';
        $user = $this->getCurrentUser();
        $model = new ProfileForm([
            'fullName' => $user->full_name,
            'username' => $user->username,
            'email' => $user->email,
        ]);

        if ($model->load($this->request->post())) {
            $model->imageFile = UploadedFile::getInstance($model, 'imageFile');
            if ($model->validate()) {
                $user->full_name = $model->fullName;
                $user->username = $model->username;
                $user->email = $model->email;
                UserImageService::apply($user, $model->imageFile);

                $attributes = ['full_name', 'username', 'email', 'updated_at', 'updated_by'];
                if ($model->imageFile !== null) {
                    $attributes = array_merge($attributes, ['image_data', 'image_mime', 'image_name']);
                }

                if ($user->save(false, $attributes)) {
                    Yii::$app->session->setFlash('success', 'Your profile was updated.');

                    return $this->redirect(['profile']);
                }

                Yii::error("Could not update profile for user ID {$user->id}.", __METHOD__);
                Yii::$app->session->setFlash('error', 'Your profile could not be updated.');
            }
        }

        return $this->render('user_profile', [
            'user' => $user,
            'model' => $model,
            'loyalty' => LoyaltyService::summary((int) $user->id),
        ]);
    }

    /**
     * Change password action
     *
     * @return Response|string
     */
    public function actionChangePassword(): Response|string
    {
        $this->layout = 'admin';
        $user = $this->getCurrentUser();
        $model = new ChangePasswordForm($user);

        if ($model->load($this->request->post()) && $model->validate()) {
            $user->setPassword($model->newPassword);
            $user->generateAuthKey();

            if ($user->save(false, ['password_hash', 'auth_key', 'updated_at', 'updated_by'])) {
                Yii::$app->user->logout();
                Yii::$app->session->setFlash(
                    'success',
                    'Your password was changed. Please login again.'
                );
                return $this->redirect(['site/login']);
            }

            Yii::error("Could not change password for user ID {$user->id}.", __METHOD__);
            Yii::$app->session->setFlash('error', 'Your password could not be changed.');
        }

        return $this->render('change_password', ['model' => $model]);
    }

    /**
     * Deaction aciton
     *
     * @return Response|string
     */
    public function actionDeactivate(): Response|string
    {
        $this->layout = 'admin';
        $user = $this->getCurrentUser();
        $model = new DeactivateForm($user);

        if ($model->load($this->request->post()) && $model->validate()) {
            $user->status = User::STATUS_DISABLED;

            if ($user->save(false, ['status', 'updated_at', 'updated_by'])) {
                Yii::$app->user->logout();
                Yii::$app->session->setFlash(
                    'success',
                    'Your account has been deactivated.',
                );

                return $this->redirect(['site/login']);
            }

            Yii::error("Could not deactivate account for user ID {$user->id}.", __METHOD__);
            Yii::$app->session->setFlash('error', 'Your account could not be deactivated.');
        }

        return $this->render('deactivate', ['model' => $model]);
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout(): Response
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    /**
     * Displays contact page.
     *
     * @return Response|string
     */
    public function actionContact(): Response|string
    {
        $model = new ContactForm();

        $contact = $model->load($this->request->post()) && $model->contact(
            $this->mailer,
            Yii::$app->params['adminEmail'],
            Yii::$app->params['senderEmail'],
            Yii::$app->params['senderName'],
        );

        if ($contact) {
            Yii::$app->session->setFlash(
                'success',
                'Thank you for contacting us. We will respond to you as soon as possible.',
            );

            return $this->refresh();
        }

        return $this->render('contact', ['model' => $model]);
    }

    /**
     * Displays about page.
     *
     * @return string
     */
    public function actionAbout(): string
    {
        return $this->render('about');
    }

    public function actionUserImage(int $id): Response
    {
        $user = User::find()->select(['id', 'image_data', 'image_mime', 'image_name', 'status'])->where(['id' => $id])->one();
        if ($user === null || $user->image_data === null || (int) $user->status !== User::STATUS_ACTIVE) {
            throw new NotFoundHttpException('User image not found.');
        }

        if (Yii::$app->user->isGuest) {
            throw new ForbiddenHttpException('You are not allowed to view this image.');
        }

        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', $user->image_mime ?: 'application/octet-stream');
        Yii::$app->response->headers->set('Content-Disposition', 'inline');
        Yii::$app->response->headers->set('Cache-Control', 'private, max-age=600');
        Yii::$app->response->data = $user->image_data;

        return Yii::$app->response;
    }
}

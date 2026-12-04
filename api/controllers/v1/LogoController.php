<?php

namespace api\controllers\v1;

use api\controllers\RestController;
use common\models\HolidayLogo;
use Yii;
use yii\caching\TagDependency;
use yii\helpers\FileHelper;
use yii\web\ForbiddenHttpException;
use yii\web\UploadedFile;

/**
 * Class LogoController
 * @package api\controllers\v1
 */
class LogoController extends RestController
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['authenticator']['except'] = ['options', 'current'];
        return $behaviors;
    }

    /**
     * {@inheritdoc}
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if (in_array($action->id, ['options', 'current'], true)) {
            return true;
        }

        if (Yii::$app->user->isGuest) {
            throw new ForbiddenHttpException('Потрібна авторизація.');
        }

        $permissions = Yii::$app->authManager->getPermissionsByUser(Yii::$app->user->id);
        if (
            !isset($permissions['managementProductView']) &&
            !isset($permissions['admin']) &&
            !isset($permissions['superadmin'])
        ) {
            throw new ForbiddenHttpException('Недостатньо прав для управління логотипами.');
        }

        return true;
    }

    /**
     * Public endpoint: returns the currently active holiday logo for today, or null.
     * GET /v1/logo/current
     *
     * @return array
     */
    public function actionCurrent()
    {
        $today = HolidayLogo::getTodayDate();
        $cacheKey = HolidayLogo::CACHE_KEY . '_' . $today;

        $cached = Yii::$app->cache->get($cacheKey);
        if ($cached !== false) {
            return $this->successResponse(['logo' => $cached ?: null]);
        }

        $logo = HolidayLogo::findActiveForDate($today);
        $data = $logo ? [
            'id' => (int)$logo->id,
            'name' => $logo->name,
            'date_from' => $logo->date_from,
            'date_to' => $logo->date_to,
            'img_url' => $logo->getImageUrl(),
        ] : null;

        Yii::$app->cache->set(
            $cacheKey,
            $data ?: 0,
            3600,
            new TagDependency(['tags' => [HolidayLogo::CACHE_KEY]])
        );

        return $this->successResponse(['logo' => $data]);
    }

    /**
     * Admin endpoint: list all holiday logos.
     * GET /v1/logo/index
     *
     * @return array
     */
    public function actionIndex()
    {
        $today = HolidayLogo::getTodayDate();
        $models = HolidayLogo::find()
            ->orderBy(['date_from' => SORT_ASC, 'id' => SORT_DESC])
            ->all();

        $logos = [];
        foreach ($models as $model) {
            /** @var HolidayLogo $model */
            $logos[] = $model->toApiArray($today);
        }

        return $this->successResponse([
            'logos' => $logos,
            'today' => $today,
        ]);
    }

    /**
     * Admin endpoint: create one holiday logo.
     * POST /v1/logo/create
     *
     * @return array
     */
    public function actionCreate()
    {
        $request = Yii::$app->request;
        $user = Yii::$app->user->getIdentity();

        $file = UploadedFile::getInstanceByName('img');
        $fileError = $this->validateUploadedImage($file);
        if ($fileError !== null) {
            return $this->failResponse([
                'message' => $fileError,
                'errors' => [['field' => 'img', 'message' => $fileError]],
            ]);
        }

        $model = new HolidayLogo();
        $model->name = trim((string)$request->post('name', ''));
        $model->date_from = trim((string)$request->post('date_from', ''));
        $model->date_to = trim((string)$request->post('date_to', ''));
        $model->active = $this->normalizeActiveFlag($request->post('active', 1));
        $model->img_path = 'pending';
        $model->user_create = $user ? $user->id : null;
        $model->user_update = $user ? $user->id : null;

        if (!$model->validate()) {
            return $this->failValidation($model);
        }

        $savedFile = $this->saveUploadedImage($file);
        if ($savedFile === null) {
            return $this->failResponse(['message' => 'Не вдалося зберегти файл зображення.']);
        }

        $model->img_path = $savedFile;
        if (!$model->save(false)) {
            $this->removeFileByName($savedFile);
            return $this->failResponse(['message' => 'Не вдалося зберегти запис у базі даних.']);
        }

        HolidayLogo::invalidateCache();

        return $this->successResponse([
            'logo' => $model->toApiArray(),
            'message' => 'Логотип успішно додано.',
        ]);
    }

    /**
     * Admin endpoint: create multiple holiday logos in a single request.
     * POST /v1/logo/create-batch
     *
     * Expects FormData:
     *   items: JSON array of { name, date_from, date_to, active }
     *   img_0, img_1, ...: image files matching item indices
     *
     * @return array
     */
    public function actionCreateBatch()
    {
        $request = Yii::$app->request;
        $user = Yii::$app->user->getIdentity();
        $rawItems = $request->post('items', '');
        $items = is_string($rawItems) ? json_decode($rawItems, true) : $rawItems;

        if (!is_array($items) || empty($items)) {
            return $this->failResponse(['message' => 'Додайте хоча б один логотип для завантаження.']);
        }

        $prepared = [];
        $activeRangesInBatch = [];
        $itemErrors = [];

        foreach ($items as $idx => $item) {
            $index = (int)$idx;
            $rowErrors = [];
            $file = UploadedFile::getInstanceByName('img_' . $index);
            $fileError = $this->validateUploadedImage($file);
            if ($fileError !== null) {
                $rowErrors['img'] = $fileError;
            }

            $model = new HolidayLogo();
            $model->name = isset($item['name']) ? trim((string)$item['name']) : '';
            $model->date_from = isset($item['date_from']) ? trim((string)$item['date_from']) : '';
            $model->date_to = isset($item['date_to']) ? trim((string)$item['date_to']) : '';
            $model->active = $this->normalizeActiveFlag(isset($item['active']) ? $item['active'] : 1);
            $model->img_path = 'pending';
            $model->user_create = $user ? $user->id : null;
            $model->user_update = $user ? $user->id : null;

            if (!$model->validate()) {
                foreach ($model->getFirstErrors() as $field => $msg) {
                    $rowErrors[$field] = $msg;
                }
            }

            if (empty($rowErrors['date_from']) && empty($rowErrors['date_to']) && (int)$model->active === 1) {
                foreach ($activeRangesInBatch as $prev) {
                    if ($prev['date_from'] <= $model->date_to && $prev['date_to'] >= $model->date_from) {
                        $rowErrors['date_from'] = sprintf(
                            'Період перетинається з іншим логотипом у формі ("%s": %s — %s).',
                            $prev['name'] ?: ('#' . ($prev['index'] + 1)),
                            $prev['date_from'],
                            $prev['date_to']
                        );
                        break;
                    }
                }
                if (empty($rowErrors['date_from'])) {
                    $activeRangesInBatch[] = [
                        'index' => $index,
                        'name' => $model->name,
                        'date_from' => $model->date_from,
                        'date_to' => $model->date_to,
                    ];
                }
            }

            if (!empty($rowErrors)) {
                $itemErrors[$index] = $rowErrors;
            } else {
                $prepared[] = [
                    'model' => $model,
                    'file' => $file,
                ];
            }
        }

        if (!empty($itemErrors)) {
            $firstMsg = 'Перевірте коректність заповнених полів та дат.';
            foreach ($itemErrors as $errSet) {
                $firstMsg = reset($errSet);
                break;
            }
            return $this->failResponse([
                'message' => $firstMsg,
                'item_errors' => $itemErrors,
            ]);
        }

        $savedFiles = [];
        $createdLogos = [];
        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach ($prepared as $entry) {
                /** @var HolidayLogo $model */
                $model = $entry['model'];
                /** @var UploadedFile $file */
                $file = $entry['file'];

                $fileName = $this->saveUploadedImage($file);
                if ($fileName === null) {
                    throw new \RuntimeException('Не вдалося зберегти файл зображення.');
                }
                $savedFiles[] = $fileName;
                $model->img_path = $fileName;

                if (!$model->save(false)) {
                    throw new \RuntimeException('Не вдалося зберегти запис логотипу.');
                }

                $createdLogos[] = $model->toApiArray();
            }

            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            foreach ($savedFiles as $fileName) {
                $this->removeFileByName($fileName);
            }
            return $this->failResponse(['message' => $e->getMessage()]);
        }

        HolidayLogo::invalidateCache();

        return $this->successResponse([
            'logos' => $createdLogos,
            'message' => count($createdLogos) > 1
                ? 'Логотипи успішно завантажено.'
                : 'Логотип успішно додано.',
        ]);
    }

    /**
     * Admin endpoint: update an existing holiday logo.
     * POST /v1/logo/update
     *
     * @return array
     */
    public function actionUpdate()
    {
        $request = Yii::$app->request;
        $user = Yii::$app->user->getIdentity();
        $id = (int)$request->post('id', 0);

        $model = HolidayLogo::findOne($id);
        if (!$model) {
            return $this->failResponse(['message' => 'Логотип не знайдено.']);
        }

        $file = UploadedFile::getInstanceByName('img');
        if ($file !== null) {
            $fileError = $this->validateUploadedImage($file);
            if ($fileError !== null) {
                return $this->failResponse([
                    'message' => $fileError,
                    'errors' => [['field' => 'img', 'message' => $fileError]],
                ]);
            }
        }

        $model->name = trim((string)$request->post('name', $model->name));
        $model->date_from = trim((string)$request->post('date_from', $model->date_from));
        $model->date_to = trim((string)$request->post('date_to', $model->date_to));
        if ($request->post('active') !== null) {
            $model->active = $this->normalizeActiveFlag($request->post('active'));
        }
        $model->user_update = $user ? $user->id : null;

        if (!$model->validate()) {
            return $this->failValidation($model);
        }

        $oldPath = $model->img_path;
        $newFileName = null;
        if ($file !== null) {
            $newFileName = $this->saveUploadedImage($file);
            if ($newFileName === null) {
                return $this->failResponse(['message' => 'Не вдалося зберегти файл зображення.']);
            }
            $model->img_path = $newFileName;
        }

        if (!$model->save(false)) {
            if ($newFileName !== null) {
                $this->removeFileByName($newFileName);
            }
            return $this->failResponse(['message' => 'Не вдалося оновити запис логотипу.']);
        }

        if ($newFileName !== null && $oldPath && $oldPath !== $newFileName) {
            $this->removeFileByName($oldPath);
        }

        HolidayLogo::invalidateCache();

        return $this->successResponse([
            'logo' => $model->toApiArray(),
            'message' => 'Логотип успішно оновлено.',
        ]);
    }

    /**
     * Admin endpoint: toggle logo active status (checks date overlap when enabling).
     * POST /v1/logo/toggle-active
     *
     * @return array
     */
    public function actionToggleActive()
    {
        $request = Yii::$app->request;
        $id = (int)($request->post('id') ?: $request->getBodyParam('id', 0));
        $model = HolidayLogo::findOne($id);
        if (!$model) {
            return $this->failResponse(['message' => 'Логотип не знайдено.']);
        }

        $user = Yii::$app->user->getIdentity();
        $model->active = (int)$model->active === 1 ? 0 : 1;
        $model->user_update = $user ? $user->id : null;

        if (!$model->validate()) {
            return $this->failValidation($model);
        }

        $model->save(false);
        HolidayLogo::invalidateCache();

        return $this->successResponse([
            'logo' => $model->toApiArray(),
            'message' => (int)$model->active === 1 ? 'Логотип активовано.' : 'Логотип деактивовано.',
        ]);
    }

    /**
     * Admin endpoint: delete a holiday logo.
     * POST /v1/logo/delete
     *
     * @return array
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = (int)($request->post('id') ?: $request->getBodyParam('id', 0));
        if ($id <= 0) {
            return $this->failResponse(['message' => 'Некоректний ID логотипу.']);
        }

        $model = HolidayLogo::findOne($id);
        if (!$model) {
            return $this->failResponse(['message' => 'Логотип не знайдено.']);
        }

        $oldPath = $model->img_path;
        if (!$model->delete()) {
            return $this->failResponse(['message' => 'Не вдалося видалити логотип.']);
        }

        $this->removeFileByName($oldPath);
        HolidayLogo::invalidateCache();

        return $this->successResponse([
            'message' => 'Логотип видалено.',
        ]);
    }

    /**
     * @param UploadedFile|null $file
     * @return string|null
     */
    protected function validateUploadedImage($file)
    {
        if (!$file) {
            return 'Оберіть файл зображення.';
        }

        $ext = strtolower((string)$file->extension);
        if (!in_array($ext, HolidayLogo::ALLOWED_EXTENSIONS, true)) {
            return 'Дозволені формати: PNG, JPG, JPEG, GIF, SVG, WEBP.';
        }

        if ($file->size > HolidayLogo::MAX_FILE_SIZE) {
            return 'Розмір файлу не повинен перевищувати 5 МБ.';
        }

        return null;
    }

    /**
     * @param UploadedFile $file
     * @return string|null
     */
    protected function saveUploadedImage(UploadedFile $file)
    {
        $uploadDir = HolidayLogo::getStorageDir();
        try {
            FileHelper::createDirectory($uploadDir, 0775, true);
        } catch (\Throwable $e) {
            return null;
        }

        $ext = strtolower((string)$file->extension);
        $fileName = str_replace('.', '_', uniqid('logo_', true)) . '.' . $ext;
        if (!$file->saveAs($uploadDir . $fileName)) {
            return null;
        }

        return $fileName;
    }

    /**
     * @param string|null $fileName
     */
    protected function removeFileByName($fileName)
    {
        if (empty($fileName)) {
            return;
        }
        $path = HolidayLogo::getStorageDir() . basename($fileName);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param mixed $val
     * @return int
     */
    protected function normalizeActiveFlag($val)
    {
        if ($val === false || $val === 0 || $val === '0' || $val === 'false' || $val === '') {
            return 0;
        }
        return 1;
    }

    /**
     * @param HolidayLogo $model
     * @return array
     */
    protected function failValidation(HolidayLogo $model)
    {
        $errors = [];
        $firstMessage = 'Помилка валідації.';
        foreach ($model->getFirstErrors() as $field => $message) {
            $errors[] = ['field' => $field, 'message' => $message];
            if ($firstMessage === 'Помилка валідації.') {
                $firstMessage = $message;
            }
        }

        return $this->failResponse([
            'message' => $firstMessage,
            'errors' => $errors,
        ]);
    }
}

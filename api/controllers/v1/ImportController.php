<?php
/**
 * Created by PhpStorm.
 * User: tik
 * Date: 06.12.2019
 * Time: 13:16
 */

namespace api\controllers\v1;

use api\controllers\RestController;
use api\models\forms\ImportForm;
use common\models\Config;
use Yii;
use yii\web\UploadedFile;

/**
 * Class ImportController
 * @package api\controllers\v1
 */
class ImportController extends RestController
{
    public function actionIndex()
    {
        if (Yii::$app->user->can('importModel') || Yii::$app->user->can('managementImportCatalog') ||
            Yii::$app->user->can('managementImportPrice') || Yii::$app->user->can('managementImportImage')) {
            $model = new ImportForm();
            if ($model->load(Yii::$app->request->post(), '')) {
                $model->files = UploadedFile::getInstanceByName('files');
                if ($model->validate()) {
                    $model->upload();
                    return $this->successResponse();
                }
            }
            $model->validate();
            return $model;
        }
        return $this->accessDenied();
    }

    /**
     * Get or update whether 1C product import accepts `props` into catalog filters.
     *
     * @return array
     */
    public function actionPropsSetting()
    {
        if (
            !Yii::$app->user->can('importModel')
            && !Yii::$app->user->can('managementImportCatalog')
            && !Yii::$app->user->can('managementImportPrice')
            && !Yii::$app->user->can('managementImportImage')
        ) {
            return $this->accessDenied();
        }

        if (Yii::$app->request->isPost) {
            $body = Yii::$app->request->getBodyParams();
            if (empty($body)) {
                $raw = Yii::$app->request->getRawBody();
                $body = json_decode($raw, true) ?: [];
            }

            $enabled = filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            Config::setValue(Config::IMPORT_PROPS_ENABLED, $enabled ? '1' : '0');
        }

        return $this->successResponse([
            'enabled' => Config::isImportPropsEnabled(),
        ]);
    }
}

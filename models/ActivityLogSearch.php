<?php

declare(strict_types=1);

namespace app\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use Yii;

class ActivityLogSearch extends ActivityLog
{
    public $username = '';
    public ?ListingFilters $filters = null;

    public function rules(): array
    {
        return [
            [['id', 'user_id', 'status_code'], 'integer'],
            [['username', 'event', 'route', 'source', 'method', 'summary'], 'string'],
            [['username', 'route', 'source', 'method', 'summary'], 'trim', 'skipOnArray' => true],
            [['event'], 'in', 'range' => array_keys(self::eventLabels())],
            [['source'], 'in', 'range' => ['web', 'api', 'mobile', 'console']],
            [['method'], 'in', 'range' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']],
        ];
    }

    public function scenarios(): array
    {
        return Model::scenarios();
    }

    public function search(array $params): ActiveDataProvider
    {
        $query = ActivityLog::find()->with('user');
        $this->filters = new ListingFilters();
        $this->filters->loadFilters(
            array_intersect_key($params, array_flip(['created_from', 'created_to'])),
            false,
            true,
            false,
        );
        $actorSort = static function (string $direction): Expression {
            $sql = Yii::$app->db->quoteSql(
                'COALESCE({{%activity_log}}.[[username_snapshot]], (SELECT [[audit_user]].[[username]] FROM {{%users}} [[audit_user]] WHERE [[audit_user]].[[id]] = {{%activity_log}}.[[user_id]]))'
            );
            return new Expression($sql . ' ' . $direction);
        };
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => ApplicationSettings::pagination(),
            'sort' => [
                'attributes' => [
                    'id',
                    'user_id',
                    'event',
                    'route',
                    'created_at',
                    'source',
                    'method',
                    'status_code',
                    'username' => [
                        'asc' => [$actorSort('ASC')],
                        'desc' => [$actorSort('DESC')],
                    ],
                ],
                'defaultOrder' => ['id' => SORT_DESC],
            ],
        ]);
        $this->load($params);
        foreach (['event', 'source', 'method'] as $key) {
            if (array_key_exists($key, $params)) {
                $this->$key = $params[$key];
            }
        }
        if (!$this->validate() || !$this->filters->validate()) {
            $query->andWhere('0=1');

            return $dataProvider;
        }

        $query->andFilterWhere([
            'id' => $this->id,
            'user_id' => $this->user_id,
            'event' => $this->event,
            'source' => $this->source,
            'method' => $this->method,
            'status_code' => $this->status_code,
        ])->andFilterWhere(['like', 'route', $this->route])
            ->andFilterWhere(['like', 'summary', $this->summary]);
        if ($this->username !== '') {
            $query->andWhere(['or',
                ['like', 'username_snapshot', $this->username],
                ['and', ['username_snapshot' => null], ['user_id' => User::find()->select('id')->where(['like', 'username', $this->username])]],
            ]);
        }
        $this->filters->apply($query);

        return $dataProvider;
    }
}

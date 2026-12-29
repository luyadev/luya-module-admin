<?php

namespace luya\admin\tests\admin\aws;

use admintests\AdminModelTestCase;
use luya\admin\aws\DeleteTagsActiveWindow;
use luya\admin\aws\DetailViewActiveWindow;
use luya\admin\aws\UserHistorySummaryActiveWindow;
use luya\admin\helpers\Angular;
use luya\admin\image\Item;
use luya\admin\models\Tag;
use luya\admin\models\TagRelation;
use luya\admin\models\User;
use luya\testsuite\fixtures\ActiveRecordFixture;
use luya\testsuite\fixtures\NgRestModelFixture;

/**
 * The admin UI compiles the content of an active window, so stored values must neither be html nor an AngularJS expression.
 */
class StoredValuesTest extends AdminModelTestCase
{
    public const VALUE = '<b title="x">stored</b> {{ 1 + 1 }}';

    private function assertInert(string $html, int $count)
    {
        $dom = new \DOMDocument();
        $internalErrors = libxml_use_internal_errors(true);
        try {
            $this->assertTrue($dom->loadHTML('<?xml encoding="utf-8"?>' . $html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($internalErrors);
        }

        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//b[@title]')->length, 'A stored value is rendered as html.');
        $this->assertSame(0, $xpath->query('//text()[contains(., "&")]')->length, 'A stored value is encoded twice.');
        $this->assertSame(0, $xpath->query('//text()[contains(., "{{ 1")][not(ancestor::*[@ng-non-bindable])]')->length, 'A stored value is compiled.');
        $this->assertSame(0, $xpath->query('//@*[contains(., "{{ 1")][not(ancestor::*[@ng-non-bindable])]')->length, 'A stored value is compiled in an attribute.');
        $this->assertSame($count, $xpath->query('//text()[contains(., "{{ 1")]')->length, 'The stored values have to be visible.');
    }

    public function testDeleteTags()
    {
        $this->createAdminLangFixture([1 => ['id' => 1, 'name' => 'en', 'short_code' => 'en', 'is_default' => 1, 'is_deleted' => 0]]);
        new NgRestModelFixture(['modelClass' => Tag::class, 'fixtureData' => [1 => ['id' => 1, 'name' => self::VALUE]]]);
        new ActiveRecordFixture(['modelClass' => TagRelation::class, 'fixtureData' => [1 => ['pk_id' => 1, 'tag_id' => 1, 'table_name' => self::VALUE]]]);

        $window = new DeleteTagsActiveWindow(['ngRestModelClass' => Tag::class]);
        $window->setItemId(1);
        $this->assertInert($window->index(), 2);

        $window = new DetailViewActiveWindow(['ngRestModelClass' => Tag::class, 'attributes' => [['label' => 'Name', 'value' => self::VALUE]]]);
        $window->setItemId(1);
        $this->assertInert($window->index(), 1);
    }

    public function testFilterImages()
    {
        $image = new class () extends Item {
            public function getSource($scheme = false)
            {
                return StoredValuesTest::VALUE;
            }

            public function getCaption()
            {
                return StoredValuesTest::VALUE;
            }
        };

        $this->assertInert($this->app->view->renderFile('@admin/views/aws/storagefilterimages/index.php', ['images' => [$image]]), 2);
    }

    public function testUserHistory()
    {
        $value = self::VALUE;
        $this->createAdminUserFixture([1 => [
            'id' => 1, 'title' => 1, 'firstname' => $value, 'lastname' => $value, 'email' => $value, 'is_deleted' => 0, 'is_api_user' => 0,
            'settings' => json_encode([$value => ['nested' => $value]]),
        ]]);
        $this->createAdminGroupFixture(1);
        $this->app->db->createCommand()->update('admin_group', ['name' => $value, 'is_deleted' => 0])->execute();
        $this->createAdminUserGroupTable();
        $this->app->db->createCommand()->insert('admin_user_group', ['user_id' => 1, 'group_id' => 1])->execute();
        $this->createAdminUserLoginFixture([1 => ['id' => 1, 'user_id' => 1, 'timestamp_create' => time(), 'ip' => $value, 'is_destroyed' => 0]]);
        $log = ['user_id' => 1, 'timestamp_create' => time(), 'table_name' => 'foo', 'pk_value' => $value, 'is_delete' => 0];
        $this->createAdminNgRestLogFixture([
            1 => ['id' => 1, 'is_insert' => 1, 'is_update' => 0, 'attributes_json' => json_encode([$value => $value, 'a' => [$value]]), 'attributes_diff_json' => '{}'] + $log,
            2 => ['id' => 2, 'is_insert' => 0, 'is_update' => 1, 'attributes_json' => json_encode(['a' => $value, 'b' => [$value]]), 'attributes_diff_json' => json_encode(['a' => $value . 1, 'b' => [$value, 1]])] + $log,
        ]);

        $window = new UserHistorySummaryActiveWindow(['ngRestModelClass' => User::class]);
        $window->setItemId(1);
        // name, email, group, setting key and value, ip, two item ids, three values of the first and four of the second log
        $this->assertInert($window->index(), 15);
    }

    /**
     * AngularJS also evaluates expressions in attributes. \u007b is the same character for its parser.
     */
    public function testOptionsOfFormElements()
    {
        $html = (string) Angular::select('model', 'label', [1 => self::VALUE]);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringContainsString('{\u007b 1 + 1 }}', $html);
    }
}

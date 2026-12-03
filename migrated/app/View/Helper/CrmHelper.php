<?php
App::uses('AppHelper', 'View/Helper');

/**
 * MedCare CRM - Legacy CakePHP View Helper
 */
class CrmHelper extends AppHelper {

    public function formatTags($tags) {
        return format_tags_legacy($tags);
    }
}

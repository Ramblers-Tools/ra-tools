<?php

/**
 * 25/10/26 CB Created
 * 11/12/26 CB signed-in users only, no User Manager check (relies on the signature)
 */

namespace Ramblers\Component\Ra_tools\Administrator\View\Ra_users;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Factory;

/**
 * View class for the user selection modal.
 */
class HtmlView extends BaseHtmlView {

    protected $items;
    protected $pagination;
    protected $state;
    public $groupSelectionValid;

    public function display($tpl = null) {
        // No User Manager check: the list only shows users when its signature is valid
        // for the signed-in user, and only the form's own access control lets the
        // field (and so the signature) be shown
        if ((int) Factory::getApplication()->getIdentity()->id === 0) {
            throw new \RuntimeException('You must be signed in to select users.', 403);
        }

        $model = $this->getModel();
        $this->items = $this->get('Items');
        $this->pagination = $this->get('Pagination');
        $this->state = $this->get('State');
        $this->groupSelectionValid = $model->hasValidGroupSelection();
        if (count($errors = $this->get('Errors'))) {
            throw new GenericDataException(implode("\n", $errors), 500);
        }

        return parent::display($tpl);
    }
}

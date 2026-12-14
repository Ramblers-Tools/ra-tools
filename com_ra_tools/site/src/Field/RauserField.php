<?php

namespace Ramblers\Component\Ra_tools\Site\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

/**
 * Modal user picker: a read-only name box with a Select button that opens a
 * searchable list of users (com_ra_tools view ra_users, layout modal).
 * The field stores the Joomla user id.
 *
 * The list shows only users who have an RA profile (#__ra_profiles) and are not
 * blocked. Search matches name, preferred name or email; the list is paged
 * using the site's default list limit.
 * The name shown is the preferred name, or the Joomla name if there is none.
 *
 * Form XML
 * --------
 *   <field name="user_id" type="rauser"
 *          addfieldprefix="Ramblers\Component\Ra_tools\Site\Field"
 *          label="User" required="true"
 *          group_code="NS01" />
 *
 * addfieldprefix  Needed unless the <form> element already has it.
 *
 * group_code      Lists only users whose home group is this code
 *                 (2-4 letters or digits, and it must exist in #__ra_groups).
 *                 Can be set at run time instead, for example in the model's
 *                 getForm():  $form->setFieldAttribute('user_id', 'group_code', $code);
 *
 * all_groups      "true" lists users from all groups; group_code is then ignored.
 *
 * You must give either group_code or all_groups="true". With neither, the field
 * shows "User selection unavailable" in place of the Select button.
 *
 * Standard attributes such as name, label, description and required work as usual.
 * <option> children, readonly and disabled are ignored.
 *
 * Who can use it
 * --------------
 * Anyone signed in who is shown the form: the field itself does not check
 * permissions, so the extension must only show the form (and accept the save)
 * for people allowed to choose a user. Signed-out visitors see
 * "User selection unavailable".
 *
 * The field works in the administrator and on the site: it opens the list
 * (view ra_users, layout modal) in whichever application the form is in.
 * The site list does not show membership numbers.
 *
 * Security and checking on save
 * -----------------------------
 * The group code (or * for all groups) is signed with the site secret, the field
 * id and the current user's id, so the picker's group cannot be changed in the
 * browser. The form also posts the signed values as
 *   ra_contact[<field id>][group_code] and ra_contact[<field id>][signature]
 * so a controller can confirm the group the user was picked from
 * (see com_ra_mailman SubscriptionController::isValidRaContactSelection).
 *
 * The posted user id is just a number in a hidden input, so the extension
 * that saves it must check it, for example that the user exists, is not
 * blocked and has an RA profile (see com_ra_events BookingModel::validate).
 *
 * More than one rauser field can be used on a page: each picker passes its own
 * field id back to the shared JavaScript function window.jSelectRaContact.
 *
 * 25/10/26 CB Created
 * 11/12/26 CB all_groups option: signs the marker * in place of a group code
 * 11/12/26 CB no User Manager check (the form decides who may pick); site list for front-end forms
 */
class RauserField extends FormField
{
    protected $type = 'rauser';

    protected function getInput(): string
    {
        $app = Factory::getApplication();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $value = (int) $this->value;
        $fieldId = (string) $this->id;
        $modalId = 'ra-user-modal-' . substr(hash('sha256', $fieldId), 0, 12);
        $label = '';

        if ($value > 0) {
            $query = $db->getQuery(true)
                ->select('COALESCE(NULLIF(' . $db->quoteName('p.preferred_name') . ", ''), " . $db->quoteName('u.name') . ')')
                ->from($db->quoteName('#__users', 'u'))
                ->leftJoin($db->quoteName('#__ra_profiles', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('u.id'))
                ->where($db->quoteName('u.id') . ' = ' . $value);
            $db->setQuery($query);
            $label = (string) $db->loadResult();
        }

        $allGroups = strtolower(trim((string) ($this->element['all_groups'] ?? ''))) === 'true';
        $groupCode = $allGroups ? '*' : strtoupper(trim((string) ($this->element['group_code'] ?? '')));
        $secret = (string) Factory::getConfig()->get('secret', '');
        $currentUserId = (int) $app->getIdentity()->id;
        // Who may pick is decided by the form that shows this field; the signature
        // below ties the picker to this field and this signed-in user
        $canSelect = ($allGroups || preg_match('/^[A-Z0-9]{2,4}$/', $groupCode) === 1)
            && $secret !== ''
            && $currentUserId > 0;
        $pickerUrl = '';
        $signature = '';

        if ($canSelect) {
            $signature = hash_hmac('sha256', $groupCode . '|' . $fieldId . '|' . $currentUserId, $secret);
            $query = http_build_query([
                'option' => 'com_ra_tools',
                'view' => 'ra_users',
                'layout' => 'modal',
                'tmpl' => 'component',
                'field' => $fieldId,
                'modal_id' => $modalId,
                'group_code' => $groupCode,
                'signature' => $signature,
            ]);
            // The list is in the administrator or the site, whichever this form is in
            $pickerUrl = rtrim(Uri::root(), '/') . ($app->isClient('administrator') ? '/administrator' : '')
                . '/index.php?' . $query;
            $app->getDocument()->getWebAssetManager()->useScript('bootstrap.modal');
        }

        $html = '<div class="input-group">';
        $html .= '<input type="hidden" name="' . $escape($this->name) . '" id="' . $escape($fieldId)
            . '" value="' . $value . '">';
        if ($canSelect) {
            $html .= '<input type="hidden" name="ra_contact[' . $escape($fieldId) . '][group_code]" value="'
                . $escape($groupCode) . '">';
            $html .= '<input type="hidden" name="ra_contact[' . $escape($fieldId) . '][signature]" value="'
                . $escape($signature) . '">';
        }
        $html .= '<input type="text" id="' . $escape($fieldId . '_name') . '" value="' . $escape($label)
            . '" class="form-control" readonly aria-label="' . $escape($this->label) . '">';

        if ($canSelect) {
            $html .= '<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#'
                . $escape($modalId) . '">Select</button>';
        } else {
            $html .= '<span class="input-group-text">User selection unavailable</span>';
        }
        $html .= '</div>';

        if ($canSelect) {
            $html .= '<div class="modal fade" id="' . $escape($modalId) . '" tabindex="-1" aria-hidden="true">'
                . '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">'
                . '<div class="modal-header"><h2 class="modal-title fs-5">Select a user</h2>'
                . '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
                . '<div class="modal-body p-0"><iframe src="' . $escape($pickerUrl) . '" title="Select a user" '
                . 'style="width:100%;height:65vh;border:0" loading="lazy"></iframe></div>'
                . '</div></div></div>';
            $html .= '<script>
                window.jSelectRaContact = function(id, title, fieldId, modalId) {
                    var field = document.getElementById(fieldId);
                    var fieldName = document.getElementById(fieldId + "_name");
                    if (field) {
                        field.value = id;
                        field.dispatchEvent(new Event("change", { bubbles: true }));
                    }
                    if (fieldName) {
                        fieldName.value = title;
                    }
                    var modalElement = document.getElementById(modalId);
                    if (modalElement && window.bootstrap && window.bootstrap.Modal) {
                        window.bootstrap.Modal.getOrCreateInstance(modalElement).hide();
                    }
                };
            </script>';
        }

        return $html;
    }
}

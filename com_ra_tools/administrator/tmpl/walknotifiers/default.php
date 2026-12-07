<?php
/**
 * 07/12/26 CB created: users registered for the walk notifier service
 */
// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;

$wa = $this->document->getWebAssetManager();
$wa->registerAndUseStyle('ramblers', 'com_ra_tools/ramblers.css');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$e = fn($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
?>

<form action="<?php echo Route::_('index.php?option=com_ra_tools&view=walknotifiers'); ?>" method="post"
      name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <div class="clearfix"></div>

                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">No users have registered for walk notifications</div>
                <?php else : ?>
                    <table class="table table-striped" id="walknotifierList">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'Name', 'preferred_name', $listDirn, $listOrder); ?></th>
                                <th scope="col">Email</th>
                                <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'Postcode', 'a.postcode', $listDirn, $listOrder); ?></th>
                                <th scope="col">Within (miles)</th>
                                <th scope="col">Length (miles)</th>
                                <th scope="col">Walk days</th>
                                <th scope="col">Weeks ahead</th>
                                <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'Send on', 'a.run_day', $listDirn, $listOrder); ?></th>
                                <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'Status', 'a.state', $listDirn, $listOrder); ?></th>
                                <th scope="col">Last sent</th>
                                <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'Registered', 'a.created', $listDirn, $listOrder); ?></th>
                                <th scope="col" class="w-3 d-none d-lg-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'ID', 'a.id', $listDirn, $listOrder); ?></th>
                            </tr>
                        </thead>
                        <tfoot>
                            <tr>
                                <td colspan="12"><?php echo $this->pagination->getListFooter(); ?></td>
                            </tr>
                        </tfoot>
                        <tbody>
                            <?php foreach ($this->items as $item) : ?>
                                <tr>
                                    <td>
                                        <?php
                                        echo $item->preferred_name === null ? '<span class="text-danger">User ' . (int) $item->user_id . ' not found</span>' : $e($item->preferred_name);
                                        if ((int) $item->block === 1) {
                                            echo ' <span class="text-danger">(blocked)</span>';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo $e($item->email); ?></td>
                                    <td><?php echo $e($item->postcode); ?></td>
                                    <td><?php echo (int) $item->radius; ?></td>
                                    <td><?php echo (int) $item->min . ' - ' . (int) $item->max; ?></td>
                                    <td><?php echo $e(implode(', ', array_map(fn($day) => substr($day, 0, 3), NotifierHelper::dayNames((string) $item->days)))); ?></td>
                                    <td><?php echo (int) $item->lookahead_weeks; ?></td>
                                    <td><?php echo $e(NotifierHelper::DAY_NAMES[(int) $item->run_day] ?? ''); ?></td>
                                    <td><?php echo ((int) $item->state === 1) ? 'On' : '<span class="text-danger">Off</span>'; ?></td>
                                    <td><?php echo $item->last_sent ? HTMLHelper::_('date', $item->last_sent, 'd M y') : ''; ?></td>
                                    <td><?php echo HTMLHelper::_('date', $item->created, 'd M y'); ?></td>
                                    <td class="d-none d-lg-table-cell"><?php echo (int) $item->id; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <input type="hidden" name="task" value=""/>
                <input type="hidden" name="boxchecked" value="0"/>
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>

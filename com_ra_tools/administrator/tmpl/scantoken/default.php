<?php

/**
 * Product scan token: the token to copy into this site's API sites record on ramblers.tools.
 * 16/12/26 CB Created
 * 16/12/26 CB Test the API button and result
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Ramblers\Component\Ra_tools\Administrator\Helpers\ScanUserHelper;

$esc = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$action = Route::_('index.php?option=com_ra_tools');
?>
<div class="container-fluid">
    <p>ramblers.tools reads which Ramblers extensions this site has installed, and their versions, through the
        RA Tools API. It signs in as the user <b><?php echo $esc(ScanUserHelper::NAME); ?></b>, which can do nothing
        else: it can't log in to the site or the administrator.</p>

    <?php foreach ($this->warnings as $warning) : ?>
        <div class="alert alert-warning"><?php echo $esc($warning); ?></div>
    <?php endforeach; ?>

    <?php if ($this->userId === 0) : ?>
        <div class="alert alert-info">The scan user has not been set up on this site yet.</div>
        <form action="<?php echo $action; ?>" method="post">
            <input type="hidden" name="task" value="scantoken.setup">
            <?php echo HTMLHelper::_('form.token'); ?>
            <button type="submit" class="btn btn-primary">Set up the scan user</button>
        </form>
    <?php else : ?>
        <table class="table w-auto">
            <tr><th scope="row">Website</th><td><?php echo $esc($this->website); ?></td></tr>
            <tr><th scope="row">Reports itself as</th><td><?php echo $this->organisationCode !== '' ? $esc($this->organisationCode)
                    : '<span class="text-danger">No Default Group code: set it in the RA Tools options</span>'; ?></td></tr>
            <tr><th scope="row">Scan user</th><td><?php echo $esc(ScanUserHelper::NAME); ?> (id <?php echo (int) $this->userId; ?>)</td></tr>
        </table>

        <?php if ($this->token === '') : ?>
            <div class="alert alert-danger">The scan user has no token. Use "Set up the scan user" to give it one.</div>
            <form action="<?php echo $action; ?>" method="post">
                <input type="hidden" name="task" value="scantoken.setup">
                <?php echo HTMLHelper::_('form.token'); ?>
                <button type="submit" class="btn btn-primary">Set up the scan user</button>
            </form>
        <?php else : ?>
            <h3>Token</h3>
            <p>On ramblers.tools, paste this into the Token of this site's record in API sites, with Sub system
                <b>RA Develop</b> and Title <b><?php echo $esc($this->organisationCode); ?></b>.</p>
            <div class="input-group mb-3" style="max-width: 60rem">
                <input type="text" class="form-control font-monospace" id="scan-token" readonly
                       value="<?php echo $esc($this->token); ?>" aria-label="Product scan token">
                <button class="btn btn-secondary" type="button" id="scan-token-copy">Copy</button>
            </div>
            <p class="text-muted">Keep it private: anyone with it can see which Ramblers extensions this site has, and their versions.</p>

            <h3>Test the API</h3>
            <p>Calls this site's inventory endpoint with this token, exactly as ramblers.tools will, and checks the
                answer against the database. Do this before giving the token to ramblers.tools.</p>
            <?php if ($this->test !== null) : ?>
                <div class="alert alert-<?php echo $this->test['ok'] ? 'success' : 'danger'; ?>">
                    <b><?php echo $esc($this->test['summary']); ?></b>
                    <?php if (count($this->test['details']) > 0) : ?>
                        <ul class="mb-0">
                            <?php foreach ($this->test['details'] as $detail) : ?>
                                <li><?php echo $esc($detail); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <div class="small text-muted mt-2">
                        Asked about <?php echo (int) $this->test['requested']; ?> extensions from <?php echo $esc($this->test['source']); ?>;
                        HTTP <?php echo (int) $this->test['status']; ?> in <?php echo $esc($this->test['seconds']); ?> s.
                        <br><span class="text-break"><?php echo $esc(strtok($this->test['url'], '?')); ?></span>
                    </div>
                </div>
            <?php endif; ?>
            <form action="<?php echo $action; ?>" method="post" class="mb-4">
                <input type="hidden" name="task" value="scantoken.test">
                <?php echo HTMLHelper::_('form.token'); ?>
                <button type="submit" class="btn btn-primary">Test the API</button>
            </form>

            <h3>New token</h3>
            <form action="<?php echo $action; ?>" method="post"
                  onsubmit="return confirm('Issue a new token? The current one stops working at once, so ramblers.tools must be given the new one.');">
                <input type="hidden" name="task" value="scantoken.renew">
                <?php echo HTMLHelper::_('form.token'); ?>
                <button type="submit" class="btn btn-danger">Issue a new token</button>
            </form>
            <script>
                document.getElementById('scan-token-copy').addEventListener('click', function () {
                    const field = document.getElementById('scan-token');
                    const done = () => { this.textContent = 'Copied'; setTimeout(() => { this.textContent = 'Copy'; }, 2000); };
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(field.value).then(done);
                    } else {
                        field.select();
                        document.execCommand('copy');
                        done();
                    }
                });
            </script>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php

function wpvivid_add_tab_storage_list()
{
    ?>
    <a href="#" id="wpvivid_tab_storage_list" class="nav-tab storage-nav-tab nav-tab-active" onclick="switchstorageTabs(event,'page-storage-list','page-storage-list')"><?php esc_html_e('Storages', 'wpvivid-backuprestore'); ?></a>
    <?php
}

function wpvivid_add_tab_storage_edit()
{
    ?>
    <a href="#" id="wpvivid_tab_storage_edit" class="nav-tab storage-nav-tab delete" onclick="switchstorageTabs(event,'page-storage_edit','page-storage_edit')" style="display: none;">
        <div id="wpvivid_tab_storage_edit_text" style="margin-right: 15px;"><?php esc_html_e('Storage Edit', 'wpvivid-backuprestore'); ?></div>
        <div class="nav-tab-delete-img">
            <img src="<?php echo esc_url(plugins_url( 'images/delete-tab.png', __FILE__ )); ?>" style="vertical-align:middle; cursor:pointer;" onclick="wpvivid_close_tab(event, 'wpvivid_tab_storage_edit', 'storage', 'wpvivid_tab_storage_list');" />
        </div>
    </a>
    <?php
}

function wpvivid_add_page_storage_list()
{
    ?>
    <div class="storage-tab-content wpvivid_tab_storage_list" id="page-storage-list">
        <div style="margin-top:10px;"><p><strong><?php esc_html_e('Please choose one storage to save your backups (remote storage)', 'wpvivid-backuprestore'); ?></strong></p></div>
        <div class="schedule-tab-block"></div>
        <div class="">
            <table class="widefat">
                <thead>
                <tr>
                    <th></th>
                    <th></th>
                    <th><?php esc_html_e( 'Storage Provider', 'wpvivid-backuprestore' ); ?></th>
                    <th class="row-title"><?php esc_html_e( 'Remote Storage Alias', 'wpvivid-backuprestore' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'wpvivid-backuprestore' ); ?></th>
                </tr>
                </thead>
                <tbody class="wpvivid-remote-storage-list" id="wpvivid_remote_storage_list">
                <?php
                $remoteslist=WPvivid_Setting::get_all_remote_options();
                $default_remote_storage='';
                foreach ($remoteslist['remote_selected'] as $value) {
                    $default_remote_storage=$value;
                }
                $i=1;
                foreach ($remoteslist as $key=>$value)
                {
                    if($key === 'remote_selected')
                    {
                        continue;
                    }
                    if ($key === $default_remote_storage)
                    {
                        $check_status = 'checked';
                    }
                    else
                    {
                        $check_status='';
                    }
                    $storage_type = $value['type'];
                    $storage_type=apply_filters('wpvivid_storage_provider_tran', $storage_type);
                   echo '<tr>
                <td>'.esc_html($i++).'</td>
                <td><input type="checkbox" name="remote_storage" value="'.esc_attr($key).'" '.esc_attr($check_status).' /></td>
                <td>'.esc_html($storage_type).'</td>
                <td class="row-title"><label for="tablecell">'.esc_html($value['name']).'</label></td>
                <td>
                    <div style="float: left;"><img src="'.esc_url(WPVIVID_PLUGIN_URL.'/admin/partials/images/Edit.png').'" onclick="click_retrieve_remote_storage(\''.esc_attr($key).'\',\''.esc_attr($value['type']).'\',\''.esc_attr($value['name']).'\'
                    );" style="vertical-align:middle; cursor:pointer;" title="'. esc_html__('Edit the remote storage', 'wpvivid-backuprestore') .'"/></div>
                    <div><img src="'.esc_url(WPVIVID_PLUGIN_URL.'/admin/partials/images/Delete.png').'" onclick="wpvivid_delete_remote_storage(\''.esc_attr($key).'\'
                    );" style="vertical-align:middle; cursor:pointer;" title="'. esc_html__('Remove the remote storage', 'wpvivid-backuprestore') .'"/></div>
                    '.($value['type'] === 'amazons3' && current_user_can('manage_options') ? '<button type="button" class="button wpvivid-test-saved-s3" data-remote-id="'.esc_attr($key).'">'.esc_html__('Test connection', 'wpvivid-backuprestore').'</button><span class="wpvivid-s3-test-result" role="status" aria-live="polite"></span>' : '').'
                </td>
                </tr>';
                }
                ?>
                </tbody>
                <tfoot>
                <tr>
                    <th colspan="5" class="row-title"><input class="button-primary" id="wpvivid_set_default_remote_storage" type="submit" name="choose-remote-storage" value="<?php esc_attr_e( 'Save Changes', 'wpvivid-backuprestore' ); ?>" /></th>
                </tr>
                </tfoot>
            </table>
        </div>
        <?php if (current_user_can('manage_options')): ?>
        <section style="margin-top: 24px;" id="wpvivid-yandex-cas">
            <h3><?php esc_html_e('Yandex Disk token (experimental)', 'wpvivid-backuprestore'); ?></h3>
            <p><?php esc_html_e('Stores an encrypted token only. No storage is registered and backups are not enabled or tested. Changing WordPress salts may make the token unreadable.', 'wpvivid-backuprestore'); ?></p>
            <p><?php esc_html_e('Token protection depends on the secrecy of WordPress salts. Check that the secret keys in wp-config.php are unique; protect the database and configuration. Migration requires the original keys.', 'wpvivid-backuprestore'); ?></p>
            <p><?php esc_html_e('Disabling or discarding the token does not revoke OAuth access at Yandex. Token data may remain in database backups or copies.', 'wpvivid-backuprestore'); ?></p>
            <p><?php esc_html_e('A check already in progress may use the old token if it is changed concurrently.', 'wpvivid-backuprestore'); ?></p>
            <label for="wpvivid-yandex-cas-token"><?php esc_html_e('New OAuth token', 'wpvivid-backuprestore'); ?></label>
            <input type="password" id="wpvivid-yandex-cas-token" autocomplete="new-password" />
            <button type="button" class="button" data-op="save" disabled><?php esc_html_e('Save or replace', 'wpvivid-backuprestore'); ?></button>
            <button type="button" class="button" data-op="disable" disabled><?php esc_html_e('Disable', 'wpvivid-backuprestore'); ?></button>
            <button type="button" class="button" data-op="recover_save" disabled><?php esc_html_e('Recover with new token', 'wpvivid-backuprestore'); ?></button>
            <button type="button" class="button" data-op="recover_disable" disabled><?php esc_html_e('Discard unreadable token', 'wpvivid-backuprestore'); ?></button>
            <button type="button" class="button" data-op="test" disabled><?php esc_html_e('Check saved token (read-only)', 'wpvivid-backuprestore'); ?></button>
            <button type="button" class="button" data-op="status"><?php esc_html_e('Refresh status', 'wpvivid-backuprestore'); ?></button>
            <p role="status" aria-live="polite"></p>
        </section>
        <script>
        jQuery(function ($) {
            var box = $('#wpvivid-yandex-cas'), version = null, input = $('#wpvivid-yandex-cas-token');
            var messages = <?php echo wp_json_encode(array(
                'absent' => __('No token saved.', 'wpvivid-backuprestore'),
                'active' => __('A token is saved.', 'wpvivid-backuprestore'),
                'disabled' => __('Token disabled.', 'wpvivid-backuprestore'),
                'unreadable' => __('Token is unreadable, possibly due to changed salts or damaged data. Explicit recovery replaces or discards it.', 'wpvivid-backuprestore'),
                'environment_unavailable' => __('Token encryption is unavailable: check OpenSSL AES-256-GCM and the WordPress authentication salt. Restore the original environment before retrying.', 'wpvivid-backuprestore'),
                'success' => __('Operation completed. Refresh status before another change.', 'wpvivid-backuprestore'),
                'test_success' => __('Account API is accessible. Backup and write access were not tested or enabled.', 'wpvivid-backuprestore'),
                'test_failed' => __('Connection check failed. Check the token and network environment.', 'wpvivid-backuprestore'),
                'conflict' => __('The token changed concurrently. Refresh status and review before retrying.', 'wpvivid-backuprestore'),
                'unknown' => __('Outcome unknown. Do not retry blindly; refresh status and investigate before acting.', 'wpvivid-backuprestore'),
                'invalid' => __('Invalid operation or token.', 'wpvivid-backuprestore'),
                'forbidden' => __('Access denied or security token expired.', 'wpvivid-backuprestore')
            )); ?>;
            function reset() { version = null; box.find('[data-op]').not('[data-op=status]').prop('disabled', true); }
            function request(op, diagnostic) {
                var refresh = false, codeForRefresh;
                var data = {action: 'wpvivid_yandex_cas', nonce: <?php echo wp_json_encode(wp_create_nonce('wpvivid_yandex_cas')); ?>, operation: op, version: version};
                if (op === 'save' || op === 'recover_save') { data.token = input.val(); input.val(''); }
                reset(); box.find('button').prop('disabled', true);
                $.post(ajaxurl, data).done(function (response) {
                    var result = response && response.data || {}, code = result.code || 'unknown';
                    if (op === 'status' && code === 'status' && typeof result.version === 'string' && result.version && ['active', 'disabled', 'absent', 'unreadable', 'environment_unavailable'].indexOf(result.state) !== -1) {
                        version = result.version;
                        if (result.state === 'unreadable') { box.find('[data-op^=recover_]').prop('disabled', false); }
                        else if (result.state === 'active' || result.state === 'disabled' || result.state === 'absent') { box.find('[data-op=save]').prop('disabled', false); if (result.state !== 'absent') box.find('[data-op=disable]').prop('disabled', false); }
                        if (result.state === 'active') box.find('[data-op=test]').prop('disabled', false);
                        code = result.state;
                    } else if (code === 'status') { code = 'unknown'; }
                    if (op === 'test' && (code === 'test_success' || code === 'test_failed')) { refresh = true; codeForRefresh = code; }
                    box.find('[role=status]').text((diagnostic ? diagnostic + ' ' : '') + (messages[code] || messages.unknown));
                }).fail(function (xhr) {
                    var code = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.code;
                    box.find('[role=status]').text((diagnostic ? diagnostic + ' ' : '') + (messages[code] || messages.unknown));
                }).always(function () {
                    if (refresh) request('status', messages[codeForRefresh]);
                    else box.find('[data-op=status]').prop('disabled', false);
                });
                data.token = null;
            }
            box.find('button').on('click', function () {
                var op = $(this).data('op');
                if (op.indexOf('recover_') === 0 && !window.confirm(<?php echo wp_json_encode(__('Permanently replace or discard the unreadable token?', 'wpvivid-backuprestore')); ?>)) return;
                request(op);
            });
            request('status');
        });
        </script>
        <section style="margin-top: 24px;">
            <h3><?php esc_html_e('Yandex Disk OAuth diagnostic (read-only)', 'wpvivid-backuprestore'); ?></h3>
            <p><?php esc_html_e('Checks account API access only. The token is not saved and no storage is added. Write access and backup functionality are not tested or enabled.', 'wpvivid-backuprestore'); ?></p>
            <label for="wpvivid-yandex-diagnostic-token"><?php esc_html_e('OAuth token', 'wpvivid-backuprestore'); ?></label>
            <input type="password" id="wpvivid-yandex-diagnostic-token" autocomplete="off" />
            <button type="button" class="button" id="wpvivid-yandex-diagnostic-button"><?php esc_html_e('Check access', 'wpvivid-backuprestore'); ?></button>
            <p id="wpvivid-yandex-diagnostic-result" role="status" aria-live="polite"></p>
        </section>
        <script>
        jQuery(function ($) {
            $('#wpvivid-yandex-diagnostic-button').on('click', function () {
                var button = $(this), input = $('#wpvivid-yandex-diagnostic-token'), result = $('#wpvivid-yandex-diagnostic-result');
                var token = input.val();
                input.val('');
                button.prop('disabled', true);
                result.text(<?php echo wp_json_encode(__('Checking account API access…', 'wpvivid-backuprestore')); ?>);
                $.post(ajaxurl, {action: 'wpvivid_yandex_diagnostic', nonce: <?php echo wp_json_encode(wp_create_nonce('wpvivid_yandex_diagnostic')); ?>, token: token})
                    .done(function (response) {
                        result.text(response && response.success ? <?php echo wp_json_encode(__('Account API is accessible. Backup and write access were not tested.', 'wpvivid-backuprestore')); ?> : <?php echo wp_json_encode(__('Connection check failed.', 'wpvivid-backuprestore')); ?>);
                    })
                    .fail(function () { result.text(<?php echo wp_json_encode(__('Connection check failed.', 'wpvivid-backuprestore')); ?>); })
                    .always(function () { button.prop('disabled', false); });
                token = null;
            });
        });
        </script>
        <?php endif; ?>
    </div>
    <script>
        jQuery('#wpvivid_remote_storage_list').on('click', '.wpvivid-test-saved-s3', function () {
            var button = jQuery(this), status = button.siblings('.wpvivid-s3-test-result');
            var messages = <?php echo wp_json_encode(array(
                'running' => __('Testing saved connection…', 'wpvivid-backuprestore'),
                'success' => __('Write, read and delete succeeded.', 'wpvivid-backuprestore'),
                'failed' => __('Connection test failed.', 'wpvivid-backuprestore'),
                'warning' => __('Warning: a test object may remain in the configured bucket and path. Search for this marker and remove it manually if present:', 'wpvivid-backuprestore'),
                'unknown' => __('Warning: the test may still be running or a test object may remain in the configured bucket and path. Check for objects starting with .wpvivid-test- before retrying.', 'wpvivid-backuprestore')
            )); ?>;
            button.prop('disabled', true);
            status.text(messages.running);
            wpvivid_post_request({action: 'wpvivid_test_saved_s3', remote_id: button.attr('data-remote-id')}, function (response) {
                try {
                    var parsed = typeof response === 'string' ? JSON.parse(response) : response;
                    if (!parsed || !parsed.success || !parsed.data) {
                        status.text(messages.failed);
                    } else {
                        var data = parsed.data;
                        var text = data.result === 'success' ? messages.success : messages.failed;
                        if (data.cleanup === 'uncertain') text += ' ' + (data.cleanup_marker ? messages.warning + ' ' + data.cleanup_marker : messages.unknown);
                        status.text(text);
                    }
                } catch (error) {
                    status.text(messages.failed + ' ' + messages.unknown);
                }
                button.prop('disabled', false);
            }, function () {
                status.text(messages.failed + ' ' + messages.unknown);
                button.prop('disabled', false);
            }, 120000);
        });

        jQuery('input[option=add-remote]').click(function(){
            var storage_type = jQuery(".storage-providers-active").attr("remote_type");
            wpvivid_add_remote_storage(storage_type);
            wpvivid_settings_changed = false;
        });

        jQuery('#wpvivid_set_default_remote_storage').click(function(){
            wpvivid_set_default_remote_storage();
            wpvivid_settings_changed = false;
        });

        /**
         * Add remote storages to the list
         *
         * @param action        - The action to add or test a remote storage
         * @param storage_type  - Remote storage types (Amazon S3, SFTP and FTP server)
         */
        function wpvivid_add_remote_storage(storage_type)
        {
            var remote_from = wpvivid_ajax_data_transfer(storage_type);
            var ajax_data;
            ajax_data = {
                'action': 'wpvivid_add_remote',
                'remote': remote_from,
                'type': storage_type
            };
            jQuery('input[option=add-remote]').css({'pointer-events': 'none', 'opacity': '0.4'});
            jQuery('#wpvivid_remote_notice').html('');
            wpvivid_post_request(ajax_data, function (data)
            {
                try
                {
                    var jsonarray = jQuery.parseJSON(data);
                    if (jsonarray.result === 'success')
                    {
                        jQuery('input[option=add-remote]').css({'pointer-events': 'auto', 'opacity': '1'});
                        jQuery('input:text[option='+storage_type+']').each(function(){
                            jQuery(this).val('');
                        });
                        jQuery('input:password[option='+storage_type+']').each(function(){
                            jQuery(this).val('');
                        });
                        wpvivid_handle_remote_storage_data(data);
                    }
                    else if (jsonarray.result === 'failed')
                    {
                        jQuery('#wpvivid_remote_notice').html(jsonarray.notice);
                        jQuery('input[option=add-remote]').css({'pointer-events': 'auto', 'opacity': '1'});
                    }
                }
                catch (err)
                {
                    wpvivid_alert_error(err);
                    jQuery('input[option=add-remote]').css({'pointer-events': 'auto', 'opacity': '1'});
                }

            }, function (XMLHttpRequest, textStatus, errorThrown)
            {
                var error_message = wpvivid_output_ajaxerror('adding the remote storage', textStatus, errorThrown);
                alert(error_message);
                jQuery('input[option=add-remote]').css({'pointer-events': 'auto', 'opacity': '1'});
            });
        }

        function wpvivid_edit_remote_storage() {
            var data_tran = 'edit-'+wpvivid_editing_storage_type;
            var remote_data = wpvivid_ajax_data_transfer(data_tran);
            var ajax_data;
            ajax_data = {
                'action': 'wpvivid_edit_remote',
                'remote': remote_data,
                'id': wpvivid_editing_storage_id,
                'type': wpvivid_editing_storage_type
            };
            jQuery('#wpvivid_remote_notice').html('');
            wpvivid_post_request(ajax_data, function(data){
                try {
                    var jsonarray = jQuery.parseJSON(data);
                    if (jsonarray.result === 'success') {
                        jQuery('#wpvivid_tab_storage_edit').hide();
                        wpvivid_click_switch_page('storage', 'wpvivid_tab_storage_list', true);
                        wpvivid_handle_remote_storage_data(data);
                    }
                    else if (jsonarray.result === 'failed') {
                        jQuery('#wpvivid_remote_notice').html(jsonarray.notice);
                    }
                }
                catch(err){
                    wpvivid_alert_error(err);
                }
            },function(XMLHttpRequest, textStatus, errorThrown) {
                var error_message = wpvivid_output_ajaxerror('editing the remote storage', textStatus, errorThrown);
                alert(error_message);
            });
        }

        /**
         * Set a default remote storage for backups.
         */
        function wpvivid_set_default_remote_storage(){
            var remote_storage = new Array();
            //remote_storage[0] = jQuery("input[name='remote_storage']:checked").val();
            jQuery.each(jQuery("input[name='remote_storage']:checked"), function()
            {
                remote_storage.push(jQuery(this).val());
            });

            var ajax_data = {
                'action': 'wpvivid_set_default_remote_storage',
                'remote_storage': remote_storage
            };
            jQuery('#wpvivid_remote_notice').html('');
            wpvivid_post_request(ajax_data, function(data){
                wpvivid_handle_remote_storage_data(data);
            }, function(XMLHttpRequest, textStatus, errorThrown) {
                var error_message = wpvivid_output_ajaxerror('setting up the default remote storage', textStatus, errorThrown);
                alert(error_message);
            });
        }

        jQuery('#wpvivid_remote_storage_list').on("click", "input", function(){
            var check_status = true;
            if(jQuery(this).prop('checked') === true){
                check_status = true;
            }
            else {
                check_status = false;
            }
            jQuery('input[name="remote_storage"]').prop('checked', false);
            if(check_status === true){
                jQuery(this).prop('checked', true);
            }
            else {
                jQuery(this).prop('checked', false);
            }
        });

        function wpvivid_delete_remote_storage(storage_id){
            var descript = '<?php esc_html_e('Deleting a remote storage will make it unavailable until it is added again. Are you sure to continue?', 'wpvivid-backuprestore'); ?>';
            var ret = confirm(descript);
            if(ret === true){
                var ajax_data = {
                    'action': 'wpvivid_delete_remote',
                    'remote_id': storage_id
                };
                wpvivid_post_request(ajax_data, function(data){
                    wpvivid_handle_remote_storage_data(data);
                },function(XMLHttpRequest, textStatus, errorThrown) {
                    var error_message = wpvivid_output_ajaxerror('deleting the remote storage', textStatus, errorThrown);
                    alert(error_message);
                });
            }
        }

        function wpvivid_handle_remote_storage_data(data){
            var i = 0;
            try {
                var jsonarray = jQuery.parseJSON(data);
                if (jsonarray.result === 'success') {
                    jQuery('#wpvivid_remote_storage_list').html('');
                    jQuery('#wpvivid_remote_storage_list').append(jsonarray.html);
                    jQuery('#upload_storage').html(jsonarray.pic);
                    jQuery('#schedule_upload_storage').html(jsonarray.pic);
                    jQuery('#wpvivid_out_of_date_remote_path').html(jsonarray.dir);
                    jQuery('#wpvivid_schedule_backup_local_remote').html(jsonarray.local_remote);
                    wpvivid_control_remote_storage(jsonarray.remote_storage);
                    jQuery('#wpvivid_remote_notice').html(jsonarray.notice);
                }
                else if(jsonarray.result === 'failed'){
                    alert(jsonarray.error);
                }
            }
            catch(err){
                wpvivid_alert_error(err);
            }
        }

        function wpvivid_control_remote_storage(has_remote){
            if(!has_remote){
                if(jQuery("input:radio[name='save_local_remote'][value='remote']").prop('checked')) {
                    alert("<?php esc_html_e('There is no default remote storage configured. Please set it up first.', 'wpvivid-backuprestore'); ?>");
                    jQuery("input:radio[name='save_local_remote'][value='local']").prop('checked', true);
                }
            }
        }

        function wpvivid_toggle_sensitive_hint($input)
        {
            var $hint = $input.next('.wpvivid-sensitive-hint');
            if($hint.length === 0) return;

            if(($input.val() || '').length > 0){
                $hint.hide();
            }else{
                $hint.show();
            }
        }

        function click_retrieve_remote_storage(id,type,name)
        {
            wpvivid_editing_storage_id = id;
            jQuery('.remote-storage-edit').hide();
            jQuery('#wpvivid_tab_storage_edit').show();
            jQuery('#wpvivid_tab_storage_edit_text').html(name);
            wpvivid_editing_storage_type=type;
            jQuery('#remote_storage_edit_'+wpvivid_editing_storage_type).fadeIn();
            wpvivid_click_switch_page('storage', 'wpvivid_tab_storage_edit', true);

            var ajax_data = {
                'action': 'wpvivid_retrieve_remote',
                'remote_id': id
            };
            wpvivid_post_request(ajax_data, function(data)
            {
                try
                {
                    var jsonarray = jQuery.parseJSON(data);
                    if (jsonarray.result === 'success')
                    {
                        var sensitive_keys = ['host','server','password','access','secret'];

                        jQuery('input:text[option=edit-'+jsonarray.type+'], textarea[option=edit-'+jsonarray.type+'], select[option=edit-'+jsonarray.type+']').each(function(){
                            var key = jQuery(this).prop('name');
                            if (jsonarray.type === 'googledrive' && (key === 'upload_chunk_size' || key === 'download_chunk_size')) {
                                if (typeof jsonarray[key] === 'undefined' || jsonarray[key] === null || jsonarray[key] === '' || isNaN(jsonarray[key])) {
                                    jsonarray[key] = 2;
                                }
                                else {
                                    jsonarray[key] = jsonarray[key] / 1024 / 1024;
                                }
                            }
                            if(sensitive_keys.indexOf(key) !== -1 && jsonarray[key]){
                                var $input = jQuery(this);
                                $input.val('');
                                $input.attr('placeholder','********');
                                if ($input.next('.wpvivid-sensitive-hint').length === 0) {
                                    $input.after(
                                        '<div class="wpvivid-sensitive-hint" style="margin-top:4px;color:#999;font-size:12px;">' +
                                        '⚠️ This value is hidden for security reasons. Please re-enter it to save changes.' +
                                        '</div>'
                                    );
                                }
                                $input.off('input.wpvividSensitive').on('input.wpvividSensitive', function(){
                                    wpvivid_toggle_sensitive_hint(jQuery(this));
                                });
                                wpvivid_toggle_sensitive_hint($input);
                            }
                            else{
                                jQuery(this).val(jsonarray[key]);
                            }
                        });

                        jQuery('input:password[option=edit-'+jsonarray.type+']').each(function(){
                            var key = jQuery(this).prop('name');
                            if(sensitive_keys.indexOf(key) !== -1 && jsonarray[key]){
                                var $input = jQuery(this);
                                $input.val('');
                                $input.attr('placeholder','********');
                                if ($input.next('.wpvivid-sensitive-hint').length === 0) {
                                    $input.after(
                                        '<div class="wpvivid-sensitive-hint" style="margin-top:4px;color:#999;font-size:12px;">' +
                                        '⚠️ This value is hidden for security reasons. Please re-enter it to save changes.' +
                                        '</div>'
                                    );
                                }
                                $input.off('input.wpvividSensitive').on('input.wpvividSensitive', function(){
                                    wpvivid_toggle_sensitive_hint(jQuery(this));
                                });
                                wpvivid_toggle_sensitive_hint($input);
                            }
                            else{
                                jQuery(this).val(jsonarray[key]);
                            }
                        });

                        jQuery('input:checkbox[option=edit-'+jsonarray.type+']').each(function() {
                            var key = jQuery(this).prop('name');
                            var value;
                            if(jsonarray[key] == '0'){
                                value = false;
                            }
                            else{
                                value = true;
                            }
                            jQuery(this).prop('checked', value);
                        });
                    }
                    else
                    {
                        alert(jsonarray.error);
                    }
                }
                catch(err)
                {
                    wpvivid_alert_error(err);
                }
            },function(XMLHttpRequest, textStatus, errorThrown)
            {
                var error_message = wpvivid_output_ajaxerror('retrieving the remote storage', textStatus, errorThrown);
                alert(error_message);
            });
        }
    </script>
    <?php
}

function wpvivid_add_page_storage_edit()
{
    ?>
    <div class="storage-tab-content wpvivid_tab_storage_edit" id="page-storage_edit" style="display:none;">
        <div><?php do_action('wpvivid_edit_remote_page'); ?></div>
    </div>
    <script>
        jQuery('input[option=edit-remote]').click(function(){
            wpvivid_edit_remote_storage();
        });
    </script>
    <?php
}

function wpvivid_storage_list($html)
{
    $html='<h2 class="nav-tab-wrapper" style="padding-bottom:0!important;">';
    $html.='<a href="#" id="wpvivid_tab_storage_list" class="nav-tab storage-nav-tab nav-tab-active" onclick="switchstorageTabs(event,\'page-storage-list\',\'page-storage-list\')">'. __('Storages', 'wpvivid-backuprestore').'</a>';
    $html.='<a href="#" id="wpvivid_tab_storage_edit" class="nav-tab storage-nav-tab delete" onclick="switchstorageTabs(event,\'page-storage_edit\',\'page-storage_edit\')" style="display: none;">
        <div id="wpvivid_tab_storage_edit_text" style="margin-right: 15px;">'.__('Storage Edit', 'wpvivid-backuprestore').'</div>
        <div class="nav-tab-delete-img">
            <img src="'.esc_url(plugins_url( 'images/delete-tab.png', __FILE__ )).'" style="vertical-align:middle; cursor:pointer;" onclick="wpvivid_close_tab(event, \'wpvivid_tab_storage_edit\', \'storage\', \'wpvivid_tab_storage_list\');" />
        </div>
    </a>';
    $html.='</h2>';
    $html.='<div class="storage-tab-content wpvivid_tab_storage_list" id="page-storage-list">
        <div style="margin-top:10px;"><p><strong>'.__('Please choose one storage to save your backups (remote storage)', 'wpvivid-backuprestore').'</strong></p></div>
        <div class="schedule-tab-block"></div>
        <div class="">
            <table class="widefat">
                <thead>
                <tr>
                    <th></th>
                    <th></th>
                    <th>'. __( 'Storage Provider', 'wpvivid-backuprestore' ).'</th>
                    <th class="row-title">'. __( 'Remote Storage Alias', 'wpvivid-backuprestore' ).'</th>
                    <th>'. __( 'Actions', 'wpvivid-backuprestore' ).'</th>
                </tr>
                </thead>
                <tbody class="wpvivid-remote-storage-list" id="wpvivid_remote_storage_list">
                ';
    $html_list='';
    $html.= apply_filters('wpvivid_add_remote_storage_list', $html_list);
    $html.='</tbody><tfoot><tr>
            <th colspan="5" class="row-title"><input class="button-primary" id="wpvivid_set_default_remote_storage" type="submit" name="choose-remote-storage" value="'.esc_attr__( 'Save Changes', 'wpvivid-backuprestore' ).'" /></th>
            </tr></tfoot></table></div></div>';

    $html .= '<script>
            jQuery(\'#wpvivid_remote_storage_list\').on("click", "input", function(){
                var check_status = true;
                if(jQuery(this).prop(\'checked\') === true){
                     check_status = true;
                }
                else {
                    check_status = false;
                }
                jQuery(\'input[name = "remote_storage"]\').prop(\'checked\', false);
                if(check_status === true){
                    jQuery(this).prop(\'checked\', true);
                 }
                else {
                    jQuery(this).prop(\'checked\', false);
                }
            });
            </script>';
    return $html;
}

add_action('wpvivid_storage_add_tab', 'wpvivid_add_tab_storage_list', 10);
add_action('wpvivid_storage_add_tab', 'wpvivid_add_tab_storage_edit', 11);
add_action('wpvivid_storage_add_page', 'wpvivid_add_page_storage_list', 10);
add_action('wpvivid_storage_add_page', 'wpvivid_add_page_storage_edit', 11);
//add_filter('wpvivid_storage_list','wpvivid_storage_list',10);
?>



<script>
    function select_remote_storage(evt, storage_page_id)
    {
        var i, tablecontent, tablinks;
        tablinks = document.getElementsByClassName("storage-providers");
        for (i = 0; i < tablinks.length; i++) {
            tablinks[i].className = tablinks[i].className.replace("storage-providers-active", "");
        }
        evt.currentTarget.className += " storage-providers-active";

        jQuery(".storage-account-page").hide();
        jQuery("#"+storage_page_id).show();
    }
    function switchstorageTabs(evt,contentName,storage_page_id) {
        // Declare all variables
        var i, tabcontent, tablinks;

        // Get all elements with class="table-list-content" and hide them
        tabcontent = document.getElementsByClassName("storage-tab-content");
        for (i = 0; i < tabcontent.length; i++) {
            tabcontent[i].style.display = "none";
        }

        // Get all elements with class="table-nav-tab" and remove the class "nav-tab-active"
        tablinks = document.getElementsByClassName("storage-nav-tab");
        for (i = 0; i < tablinks.length; i++) {
            tablinks[i].className = tablinks[i].className.replace(" nav-tab-active", "");
        }

        // Show the current tab, and add an "storage-menu-active" class to the button that opened the tab
        document.getElementById(contentName).style.display = "block";
        evt.currentTarget.className += " nav-tab-active";

        var top = jQuery('#'+storage_page_id).offset().top-jQuery('#'+storage_page_id).height();
        jQuery('html, body').animate({scrollTop:top}, 'slow');
    }
</script>
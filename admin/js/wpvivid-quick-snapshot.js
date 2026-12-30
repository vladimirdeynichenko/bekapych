function wpvivid_post_request_quick(ajax_data, callback, error_callback, time_out){
    if(typeof time_out === 'undefined')    time_out = 30000;
    ajax_data.nonce=wpvivid_quick_snapshot_ajax_object.ajax_nonce;
    jQuery.ajax({
        type: "post",
        url: wpvivid_quick_snapshot_ajax_object.ajax_url,
        data: ajax_data,
        cache:false,
        success: function (data, textStatus, XMLHttpRequest) {
            // A lost database connection comes back as an HTML page with status 200.
            if (typeof data === 'string' && /^\s*<(?:h1|!doctype|html|br\s*\/?>\s*<b>\s*(?:fatal|parse))/i.test(data)) {
                error_callback(XMLHttpRequest, 'error', '');
                return;
            }
            callback(data);
        },
        error: function (XMLHttpRequest, textStatus, errorThrown) {
            error_callback(XMLHttpRequest, textStatus, errorThrown);
        },
        timeout: time_out
    });
}


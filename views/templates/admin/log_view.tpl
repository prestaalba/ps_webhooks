<div class="panel">
  <div class="panel-heading">
    <i class="icon-list"></i> #{$log->id|intval} &mdash; {$log->action|escape:'html':'UTF-8'} {$log->entity|escape:'html':'UTF-8'}
    {if $log->test}<span class="badge">TEST</span>{/if}
    <span class="panel-heading-action">
      <a class="list-toolbar-btn" href="{$back_url|escape:'html':'UTF-8'}"><i class="process-icon-back"></i></a>
    </span>
  </div>

  <table class="table">
    <tr><th style="width:180px">Date</th><td>{$log->date_add|escape:'html':'UTF-8'}</td></tr>
    <tr><th>URL</th><td>{$log->url|escape:'html':'UTF-8'}</td></tr>
    <tr><th>HTTP status</th><td>{if $log->http_code}{$log->http_code|intval}{else}&mdash;{/if}</td></tr>
    <tr><th>Attempt</th><td>{$log->attempt|intval}{if $log->id_origin} (retry of #{$log->id_origin|intval}){/if}</td></tr>
    {if $log->next_retry}<tr><th>Next automatic retry</th><td>{$log->next_retry|escape:'html':'UTF-8'}</td></tr>{/if}
    <tr><th>Duration</th><td>{$log->duration|intval} ms</td></tr>
    {if $log->error}<tr><th>Error</th><td class="text-danger">{$log->error|escape:'html':'UTF-8'}</td></tr>{/if}
  </table>

  <p><a class="btn btn-primary" href="{$resend_url|escape:'html':'UTF-8'}"><i class="icon-refresh"></i> Resend this request</a></p>

  <h4>Request headers <small>(sensitive values are masked)</small></h4>
  <pre style="max-height:200px;overflow:auto">{$log->request_headers|escape:'html':'UTF-8'}</pre>

  <h4>Request body sent</h4>
  <pre style="max-height:500px;overflow:auto">{$request_body|escape:'html':'UTF-8'}</pre>

  <h4>Response body</h4>
  <pre style="max-height:400px;overflow:auto">{if $response_body !== ''}{$response_body|escape:'html':'UTF-8'}{else}<em>(empty)</em>{/if}</pre>
</div>

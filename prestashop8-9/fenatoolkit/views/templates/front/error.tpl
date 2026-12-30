<div class="alert alert-danger">
  <p>{l s='Payment could not be processed at this time.' mod='fenatoolkit'}</p>
  {if isset($fena_error_code) && isset($fena_error_message)}
  <p><strong>{l s='Error Code:' mod='fenatoolkit'}</strong> {$fena_error_code}</p>
  <p><strong>{l s='Error Message:' mod='fenatoolkit'}</strong> {$fena_error_message}</p>
  {/if}
  {if isset($fena_raw_response) && $fena_raw_response}
  <p><strong>{l s='API Response:' mod='fenatoolkit'}</strong></p>
  <pre style="background:#f5f5f5;padding:10px;overflow:auto;max-height:300px;">{$fena_raw_response|escape:'htmlall':'UTF-8'}</pre>
  {/if}
</div>
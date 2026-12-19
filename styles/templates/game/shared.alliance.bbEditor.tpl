<div class="ally-bb-editor" data-image-hosts="{$bbImageHosts|escape:'html'}" data-label-refused="{$LNG.bb_image_refused|escape:'html'}" data-label-bad-image="{$LNG.al_bb_bad_image|escape:'html'}" data-label-bad-link="{$LNG.al_bb_bad_link|escape:'html'}">
	<div class="ally-bb-toolbar" role="toolbar" aria-label="{$LNG.al_bb_toolbar|escape:'html'}" aria-controls="{$editorId}" hidden>
		<button type="button" class="ally-bb-btn" data-bb="b" title="{$LNG.al_bb_bold|escape:'html'}" aria-label="{$LNG.al_bb_bold|escape:'html'}"><strong>G</strong></button>
		<button type="button" class="ally-bb-btn" data-bb="i" title="{$LNG.al_bb_italic|escape:'html'}" aria-label="{$LNG.al_bb_italic|escape:'html'}"><em>I</em></button>
		<button type="button" class="ally-bb-btn" data-bb="u" title="{$LNG.al_bb_underline|escape:'html'}" aria-label="{$LNG.al_bb_underline|escape:'html'}"><u>S</u></button>
		<button type="button" class="ally-bb-btn" data-bb="del" title="{$LNG.al_bb_strike|escape:'html'}" aria-label="{$LNG.al_bb_strike|escape:'html'}"><del>abc</del></button>
		<span class="ally-bb-sep" aria-hidden="true"></span>
		<button type="button" class="ally-bb-btn" data-bb="h2">{$LNG.al_bb_heading}</button>
		<button type="button" class="ally-bb-btn" data-bb="center">{$LNG.al_bb_center}</button>
		<button type="button" class="ally-bb-btn" data-bb-toggle="color" aria-haspopup="true" aria-expanded="false"><span class="ally-bb-color-dot" aria-hidden="true"></span>{$LNG.al_bb_color}</button>
		<button type="button" class="ally-bb-btn" data-bb="quote">{$LNG.al_bb_quote}</button>
		<button type="button" class="ally-bb-btn" data-bb="list">{$LNG.al_bb_list}</button>
		<span class="ally-bb-sep" aria-hidden="true"></span>
		<button type="button" class="ally-bb-btn" data-bb-toggle="img" aria-haspopup="true" aria-expanded="false">{$LNG.al_bb_image}</button>
		{if $editorPreview}
		<button type="button" class="ally-bb-btn ally-bb-preview-btn" data-bb-preview aria-pressed="false" data-label-preview="{$LNG.al_bb_preview|escape:'html'}" data-label-edit="{$LNG.al_bb_edit|escape:'html'}" data-empty="{$LNG.al_bb_preview_empty|escape:'html'}">{$LNG.al_bb_preview}</button>
		{/if}
	</div>
	<div class="ally-bb-pop" data-bb-pop="color" hidden>
		<div class="ally-bb-swatches">
			{foreach ['#8ad3e8', '#8be29a', '#f2c14e', '#ff9f5a', '#ff6b81', '#c39bff', '#ffffff', '#9fb3bf'] as $swatch}
			<button type="button" class="ally-bb-swatch" data-bb-color="{$swatch}" style="background:{$swatch}" title="{$swatch}" aria-label="{$LNG.al_bb_color|escape:'html'} {$swatch}"></button>
			{/foreach}
		</div>
		<div class="ally-actions"><button type="button" class="ally-btn ally-btn--small" data-bb-cancel>{$LNG.al_bb_cancel}</button></div>
	</div>
	<div class="ally-bb-pop" data-bb-pop="img" hidden>
		<label class="ally-field"><span class="ally-field-label">{$LNG.al_bb_image_url}</span><input type="text" inputmode="url" data-bb-field="href" placeholder="https://i.imgur.com/exemple.png" autocomplete="off" spellcheck="false"></label>
		<p class="ally-hint">{$LNG.al_bb_media_rule}<br><span class="ally-hosts">{$bbImageHosts}</span></p>
		<p class="ally-bb-error" role="alert" hidden></p>
		<div class="ally-actions"><button type="button" class="ally-btn ally-btn--primary ally-btn--small" data-bb-insert>{$LNG.al_bb_insert}</button><button type="button" class="ally-btn ally-btn--small" data-bb-cancel>{$LNG.al_bb_cancel}</button></div>
	</div>
	<textarea name="text" id="{$editorId}" rows="{$editorRows|default:12}" class="ally-input ally-bb-input">{$editorValue}</textarea>
	{if $editorPreview}<div class="ally-bb-preview ally-bb-content" aria-live="polite" hidden></div>{/if}
</div>

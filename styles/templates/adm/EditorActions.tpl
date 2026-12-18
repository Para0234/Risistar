{if !isset($canEdit) || $canEdit}
<div class="ed-actions">
	{if !empty($delta)}
	<select aria-label="Opération" class="ed-operation">
		<option value="add">+ Ajouter</option>
		<option value="delete">− Retirer</option>
	</select>
	{/if}
	<button type="reset">Annuler</button>
	<button type="submit"{if !empty($delta)} name="add" value="1"{/if}>Enregistrer</button>
</div>
{/if}

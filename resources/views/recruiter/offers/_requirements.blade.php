<div style="margin:24px 0;padding:18px;border:1px solid #e4e8f0;border-radius:12px">
    <h2>Critères de matching</h2>
    <p class="muted">Ajoutez jusqu’à 6 critères. Le poids détermine leur importance relative dans le score. Les critères non pris en charge restent à vérifier manuellement.</p>
    @php
        $savedRequirements = old('requirements', isset($offer) ? $offer->requirements->map(fn($r) => ['category'=>$r->category,'name'=>$r->name,'importance'=>$r->importance,'weight'=>$r->weight,'minimum_level'=>$r->minimum_level])->all() : []);
    @endphp
    @for($i = 0; $i < 6; $i++)
        @php $item = $savedRequirements[$i] ?? []; @endphp
        <div class="grid" style="padding:12px 0;border-top:1px solid #eef0f4">
            <div class="field"><label>Catégorie</label><select name="requirements[{{ $i }}][category]">
                <option value="">— Aucun critère —</option>
                @foreach(['skill'=>'Compétence','language'=>'Langue','experience'=>'Expérience (années)','other'=>'Autre / vérification manuelle'] as $value=>$label)
                    <option value="{{ $value }}" @selected(($item['category'] ?? '')===$value)>{{ $label }}</option>
                @endforeach
            </select></div>
            <div class="field"><label>Critère / valeur</label><input name="requirements[{{ $i }}][name]" maxlength="120" value="{{ $item['name'] ?? '' }}" placeholder="Excel, en, 3..."></div>
            <div class="field"><label>Importance</label><select name="requirements[{{ $i }}][importance]"><option value="required" @selected(($item['importance'] ?? 'required')==='required')>Obligatoire</option><option value="preferred" @selected(($item['importance'] ?? '')==='preferred')>Souhaité</option></select></div>
            <div class="field"><label>Poids (1–100)</label><input type="number" min="1" max="100" name="requirements[{{ $i }}][weight]" value="{{ $item['weight'] ?? 1 }}"></div>
            <div class="field"><label>Niveau CECRL minimum</label><select name="requirements[{{ $i }}][minimum_level]"><option value="">Non applicable</option>@foreach(['A1','A2','B1','B2','C1','C2'] as $level)<option value="{{ $level }}" @selected(($item['minimum_level'] ?? '')===$level)>{{ $level }}</option>@endforeach</select></div>
        </div>
    @endfor
    <p class="muted">Pour une langue, utilisez son code ISO à deux lettres (fr, en, de, es) et choisissez un niveau minimum. Pour l’expérience, indiquez un nombre d’années. Les compétences doivent correspondre aux compétences déclarées dans les profils.</p>
</div>

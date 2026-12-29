<x-field name="name" label="Name" maxlength="100" placeholder="e.g. Merit Scholarship" :value="$scholarship?->name" required />
<x-field name="kind" label="Type" :options="\App\Models\Scholarship::KINDS" :value="$scholarship?->kind" required />
<x-field name="value" label="Percentage or amount" type="number" min="0.01" step="0.01" placeholder="e.g. 25 or 1000" :value="$scholarship?->value" required />
<x-field name="description" label="Description" maxlength="500" :value="$scholarship?->description" />

<x-field name="from" label="First month" type="month" :value="today()->format('Y-m')" required />
<x-field name="until" label="Last month" type="month" title="Leave it empty for no end" />

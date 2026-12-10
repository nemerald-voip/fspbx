<template>
    <TransitionRoot as="div" :show="show">
        <Dialog as="div" class="relative z-10">
            <TransitionChild as="div" enter="ease-out duration-300" enter-from="opacity-0" enter-to="opacity-100"
                leave="ease-in duration-200" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" />
            </TransitionChild>
            <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
                <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                    <TransitionChild as="template" enter="ease-out duration-300"
                        enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                        enter-to="opacity-100 translate-y-0 sm:scale-100" leave="ease-in duration-200"
                        leave-from="opacity-100 translate-y-0 sm:scale-100"
                        leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

                        <DialogPanel
                            class="relative transform  rounded-lg bg-white px-4 pb-4 pt-5 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-2xl sm:p-6">

                            <Vueform ref="form$" :endpoint="submitForm" @success="handleSuccess" @error="handleError"
                                @mounted="form => form.disableValidation()"
                                @response="showServerFormErrors" :display-errors="false" :default="{
                                    country: saved?.country,
                                    region: saved?.region,
                                    mode: saved?.mode ?? 'all',
                                    holiday_ids: Object.keys(saved?.holidays ?? {}),
                                    holiday_type: options.item.holiday_type,
                                    description: options.item.description,
                                    start_date: options.item.start_date,
                                    start_time: options.item.start_time,
                                    end_date: options.item.end_date,
                                    end_time: options.item.end_time,
                                    mday: options.item.mday,
                                    mon: options.item.mon,
                                    mweek: options.item.mweek,
                                    wday: options.item.wday,
                                    week: options.item.week,
                                    action: options.item.action,
                                    target: { value: options.item.target_id },
                                    us_holiday:
                                        usHolidays.find(h =>
                                            (h.value.mon ?? '') === (options.item.mon ?? '') &&
                                            (h.value.mday ?? '') === (options.item.mday ?? '') &&
                                            (h.value.wday ?? '') === (options.item.wday ?? '') &&
                                            (h.value.mweek ?? '') === (options.item.mweek ?? '')
                                        )
                                        ?? null,
                                    ca_holiday:
                                        caHolidays.find(h =>
                                            (h.value.mon ?? '') === (options.item.mon ?? '') &&
                                            (h.value.mday ?? '') === (options.item.mday ?? '') &&
                                            (h.value.wday ?? '') === (options.item.wday ?? '') &&
                                            (h.value.mweek ?? '') === (options.item.mweek ?? '')
                                        )
                                        ?? null,
                                    uk_holiday:
                                        ukHolidays.find(h =>
                                            (h.value.mon ?? '') === (options.item.mon ?? '') &&
                                            (h.value.mday ?? '') === (options.item.mday ?? '') &&
                                            (h.value.wday ?? '') === (options.item.wday ?? '') &&
                                            (h.value.mweek ?? '') === (options.item.mweek ?? '')
                                        )
                                        ?? null
                                }">
                                <StaticElement name="h4" tag="h4" :content="options.item.uuid ? $t('Update Holiday') : $t('Add New Holiday')" />
                                <SelectElement name="holiday_type" :items="types" :search="true" :native="false" :label="$t('Holiday Type')" input-type="search"
                                    @change="handleHolidayTypeChange" autocomplete="off"
                                    :placeholder="$t('Select Holiday Type')" :floating="false" />


                                <SelectElement name="country" :items="options.countries" :search="true" :native="false"
                                    :label="$t('Country')" :floating="false" :conditions="calendarType" @change="countryChanged" />
                                <SelectElement name="region" :items="calendar?.regions ?? []" :search="true" :native="false"
                                    :label="$t('State or region')" :placeholder="$t('National calendar')" :floating="false"
                                    :conditions="[...calendarType, () => Boolean(calendar?.regions.length)]" @change="regionChanged" />
                                <RadiogroupElement name="mode" :label="$t('Holidays to include')" :conditions="calendarType"
                                    :items="{ all: $t('All public holidays'), selected: $t('Choose holidays') }"
                                    :description="$t('Selections apply each year on the actual holiday dates.')" />
                                <CheckboxgroupElement name="holiday_ids" :label="$t('Holidays to include each year')" :items="holidayChoices"
                                    :conditions="[...calendarType, ['mode', 'selected']]" />
                                <StaticElement name="calendar_preview" :conditions="calendarType">
                                    <section v-if="country" class="rounded-md border border-gray-200 p-3" aria-live="polite">
                                        <div class="flex items-center justify-between gap-3">
                                            <h4 class="font-semibold text-gray-900">{{ $t('Calendar preview') }}</h4>
                                            <select v-if="years.length" v-model.number="previewYear" :aria-label="$t('Preview year')"
                                                class="rounded-md border-gray-300 py-1 text-sm">
                                                <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                                            </select>
                                        </div>
                                        <p v-if="calendarError" class="mt-2 text-sm text-red-700">{{ calendarError }}
                                            <button type="button" class="underline" @click="loadCalendar">{{ $t('Retry') }}</button>
                                        </p>
                                        <p v-else-if="!calendar" class="mt-2 text-sm">{{ $t('Loading calendar…') }}</p>
                                        <p v-else-if="!years.length" class="mt-2 text-sm">{{ $t('Update FS PBX for more calendar years.') }}</p>
                                        <template v-else>
                                            <div class="mt-2 max-h-56 overflow-auto">
                                                <table class="w-full text-left text-sm">
                                                    <thead class="sticky top-0 bg-white text-gray-600"><tr>
                                                        <th class="py-2">{{ $t('Date') }}</th><th>{{ $t('Holiday') }}</th><th>{{ $t('Hours') }}</th>
                                                    </tr></thead>
                                                    <tbody class="divide-y divide-gray-100">
                                                        <tr v-for="row in preview" :key="row.date + row.id + row.start">
                                                            <td class="whitespace-nowrap py-2 pr-3">{{ row.date }}</td>
                                                            <td class="pr-3">{{ calendar.names[row.id] }}</td>
                                                            <td>{{ row.start === 'unconfirmed' ? $t('Hours unconfirmed · excluded') : row.start ? row.start + '–23:59' : $t('All day') }}</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                                <p v-if="!preview.length" class="py-2 text-sm">{{ $t('No matching dates in this year.') }}</p>
                                            </div>
                                            <p class="mt-2 text-xs text-gray-600">{{ $t('Schedule time zone') }} · {{ calendar.timezone }}</p>
                                        </template>
                                    </section>
                                </StaticElement>
                                <StaticElement name="p1" tag="p" :conditions="[
                                    [
                                        'holiday_type',
                                        'in',
                                        [
                                            'us_holiday',
                                            'ca_holiday',
                                            'uk_holiday',
                                        ],
                                    ],
                                ]">

                                    <div class="rounded-md bg-blue-50 p-4">
                                        <div class="flex">
                                            <div class="shrink-0">
                                                <InformationCircleIcon class="size-5 text-blue-400"
                                                    aria-hidden="true" />
                                            </div>

                                            <div class="ml-3">
                                                {{ $t('Choose from the list of holidays. Each selection automatically applies the exception on that exact holiday date.') }}
                                            </div>
                                        </div>
                                    </div>

                                </StaticElement>

                                <StaticElement name="p2" tag="p" :conditions="[
                                    [
                                        'holiday_type',
                                        'in',
                                        [
                                            'single_date',
                                        ],
                                    ],
                                ]">

                                    <div class="rounded-md bg-blue-50 p-4">
                                        <div class="flex">
                                            <div class="shrink-0">
                                                <InformationCircleIcon class="size-5 text-blue-400"
                                                    aria-hidden="true" />
                                            </div>

                                            <div class="ml-3">
                                                {{ $t('Define a holiday for one specific calendar date. Pick your date and, if needed, enter a start and/or end time. Leaving the time fields blank will cover the entire day from 00:00 to 23:59.') }}
                                            </div>
                                        </div>
                                    </div>

                                </StaticElement>

                                <StaticElement name="p3" tag="p" :conditions="[
                                    [
                                        'holiday_type',
                                        'in',
                                        [
                                            'date_range',
                                        ],
                                    ],
                                ]">

                                    <div class="rounded-md bg-blue-50 p-4">
                                        <div class="flex">
                                            <div class="shrink-0">
                                                <InformationCircleIcon class="size-5 text-blue-400"
                                                    aria-hidden="true" />
                                            </div>

                                            <div class="ml-3">
                                                {{ $t('Create an exception spanning multiple days. Select a “From” date and a “To” date, and optionally specify start/end times for each day. If you leave the time fields blank, each day in the range will default to a full-day exception.') }}
                                            </div>
                                        </div>
                                    </div>

                                </StaticElement>

                                <StaticElement name="p" tag="p" :conditions="[
                                    [
                                        'holiday_type',
                                        'in',
                                        [
                                            'recurring_pattern',
                                        ],
                                    ],
                                ]">

                                    <div class="rounded-md bg-blue-50 p-4">
                                        <div class="flex">
                                            <div class="shrink-0">
                                                <InformationCircleIcon class="size-5 text-blue-400"
                                                    aria-hidden="true" />
                                            </div>

                                            <div class="ml-3"
                                                v-html="$t('<strong>Understanding Recurring Patterns:</strong> This form helps you define specific time periods based on a <strong>recurring pattern</strong>. If you set multiple options (like a specific month and a specific day of the week), the condition will only be met when <strong>all</strong> selected criteria are true simultaneously. Any field you leave blank will not restrict the condition (for example, leaving <strong>Month</strong> blank means “every month”).')">
                                            </div>
                                        </div>
                                    </div>

                                </StaticElement>

                                <SelectElement name="us_holiday" :search="true" :native="false" :label="$t('US Holiday')"
                                    :items="usHolidays" input-type="search" autocomplete="off" :object="true"
                                    @change="handleUSHolidayUpdate" :placeholder="$t('Select US Holiday')" :floating="false"
                                    :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'us_holiday',
                                            ],
                                        ],
                                    ]" />

                                <SelectElement name="ca_holiday" :search="true" :native="false" :label="$t('Canadian Holiday')"
                                    :submit="false" :items="caHolidays" input-type="search" autocomplete="off"
                                    :object="true" @change="handleCAHolidayUpdate" :placeholder="$t('Select Canadian Holiday')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'ca_holiday',
                                            ],
                                        ],
                                    ]" />

                                <SelectElement name="uk_holiday" :search="true" :native="false" :label="$t('UK Holiday')"
                                    :submit="false" :items="ukHolidays" input-type="search" autocomplete="off"
                                    :object="true" @change="handleUKHolidayUpdate" :placeholder="$t('Select UK Holiday')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'uk_holiday',
                                            ],
                                        ],
                                    ]" />

                                <TextElement name="description" :label="$t('Holiday Description')"
                                    :description="$t('Enter a clear, descriptive name for this holiday (e.g. ‘Company Annual Picnic’).')"
                                    :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'single_date',
                                                'date_range',
                                                'recurring_pattern',
                                            ],
                                        ],
                                    ]" />

                                <DateElement name="start_date" display-format="MMMM DD, YYYY" load-format="DD/MM/YYYY"
                                    :label="(el$) => {
                                        if (el$.form$.el$('holiday_type').value == 'single_date') {
                                            return trans('Date')
                                        }

                                        if (el$.form$.el$('holiday_type').value == 'date_range') {
                                            return trans('Start Date')
                                        }

                                    }" :columns="{
                                        default: {
                                            container: 6,
                                        },
                                        sm: {
                                            container: 4,
                                        },
                                    }" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'single_date',
                                                'date_range',
                                            ],
                                        ],
                                    ]" />
                                <DateElement name="start_time" :label="$t('Start Time')" :date="false" :time="true"
                                    :hour24="false" value-format="HH:mm" :columns="{
                                        default: {
                                            container: 6,
                                        },
                                        sm: {
                                            container: 4,
                                        },
                                    }" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'single_date',
                                                'date_range',
                                            ],
                                        ],
                                    ]" />
                                <GroupElement name="container" :conditions="[
                                    [
                                        'holiday_type',
                                        'in',
                                        [
                                            'date_range',
                                        ],
                                    ],
                                ]" />
                                <DateElement name="end_date" display-format="MMMM DD, YYYY" :label="$t('End Date')" :columns="{
                                    default: {
                                        container: 6,
                                    },
                                    sm: {
                                        container: 4,
                                    },
                                }" :conditions="[
                                    [
                                        'holiday_type',
                                        'in',
                                        [
                                            'date_range',
                                        ],
                                    ],
                                ]" />
                                <DateElement name="end_time" :label="$t('End Time')" :date="false" :time="true" :hour24="false"
                                    value-format="HH:mm" :columns="{
                                        default: {
                                            container: 6,
                                        },
                                        sm: {
                                            container: 4,
                                        },
                                    }" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'single_date',
                                                'date_range',
                                            ],
                                        ],
                                    ]" />
                                <GroupElement name="container_1" />

                                <SelectElement name="mon" :items="monthOptions" :search="true" :native="false"
                                    input-type="search" autocomplete="off" :label="$t('Month')" :strict="false"
                                    :description="$t('Select the month of the year. Leave blank for any month.')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'recurring_pattern',
                                            ],
                                        ],
                                    ]" />
                                <SelectElement name="mday" :items="dayOfMonthOptions" :search="true" :native="false"
                                    input-type="search" autocomplete="off" :label="$t('Day of Month')"
                                    :description="$t('Select the day of the month (1-31). For example, choose \'15\' for the 15th day of the month. Leave blank for any day.')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'recurring_pattern',
                                            ],
                                        ],
                                    ]" />
                                <SelectElement name="week" :items="weekOfYearOptions" :search="true" :native="false"
                                    input-type="search" autocomplete="off" :label="$t('Week of Year')" :strict="false"
                                    :description="$t('Select the week of the year (1-53). Week 1 is the week containing January 1st. Leave blank for any week.')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'recurring_pattern',
                                            ],
                                        ],
                                    ]" />
                                <SelectElement name="mweek" :items="weekOfMonthOptions" :search="true" :native="false"
                                    input-type="search" autocomplete="off" :label="$t('Week of Month')" :strict="false"
                                    :description="$t('Select the occurrence of a weekday within the month. For example, to specify the 2nd Friday of the month, select \'2\' here and \'Friday\' in the \'Day of Week\' field. \'6\' specifically means the last occurrence of the chosen weekday in the month. Leave blank for any week of the month.')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'recurring_pattern',
                                            ],
                                        ],
                                    ]" />
                                <SelectElement name="wday" :items="dayOfWeekOptions" :search="true" :native="false"
                                    input-type="search" autocomplete="off" :label="$t('Day of Week')" :strict="false"
                                    :description="$t('Select the day of the week. This is often used in conjunction with \'Week of Month\'. Leave blank for any day of the week.')"
                                    :floating="false" :conditions="[
                                        [
                                            'holiday_type',
                                            'in',
                                            [
                                                'recurring_pattern',
                                            ],
                                        ],
                                    ]" />


                                <StaticElement name="action_header" tag="p"
                                    :content="$t('Define how incoming calls are handled during this holiday.')"
                                    :conditions="[['holiday_type', '!=', null],]" />

                                <SelectElement name="action" :items="options.routing_types" label-prop="name"
                                    :search="true" :native="false" :label="$t('Choose Action')" input-type="search"
                                    autocomplete="off" :placeholder="$t('Choose Action')" :floating="false" :strict="false"
                                    :columns="{ sm: { container: 6, }, }" @change="(newValue, oldValue, el$) => {
                                        let target = el$.form$.el$('target')

                                        // only clear when this isn’t the very first time (i.e. oldValue was set)
                                        if (oldValue !== null && oldValue !== undefined) {
                                            target.clear();
                                        }

                                        // target.clear()
                                        target.updateItems()
                                    }" :conditions="[['holiday_type', '!=', null],]" />

                                <SelectElement name="target" :items="async (query, input) => {
                                    let action = input.$parent.el$.form$.el$('action');

                                    try {
                                        let response = await action.$vueform.services.axios.post(
                                            options.routes.get_routing_options,
                                            { category: action.value }
                                        );

                                        if (input.externalValue) {
                                            const opts = response.data.options;
                                            // extract the raw value (in case externalValue might be a string or object)
                                            const lookupValue = typeof input.externalValue === 'string'
                                                ? input.externalValue
                                                : input.externalValue?.value;

                                            const selectedOption = opts.find(o => o.value === lookupValue);

                                            // console.log(selectedOption);
                                            input.update(selectedOption)
                                        }
                                        // console.log(response.data.options);
                                        return response.data.options;
                                    } catch (error) {
                                        // emits('error', error);
                                        return [];  // Return an empty array in case of error
                                    }
                                }" :search="true" label-prop="name" :native="false" :label="$t('Target')" input-type="search"
                                    allow-absent :object="true" autocomplete="off" :placeholder="$t('Choose Target')"
                                    :floating="false" :strict="false" :columns="{ sm: { container: 6, }, }" :conditions="[
                                        ['action', 'not_empty'],
                                        ['action', 'not_in', ['check_voicemail', 'company_directory', 'hangup']]
                                    ]" />


                                <GroupElement name="container_3" />
                                <ButtonElement name="reset" :button-label="$t('Cancel')" :secondary="true" :resets="true"
                                    @click="emits('close')" :columns="{
                                        container: 6,
                                    }" />
                                <ButtonElement name="submit" :button-label="$t('Save')" :submits="true" align="right" :columns="{
                                    container: 6,
                                }" />
                            </Vueform>
                        </DialogPanel>


                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>

<script setup>
import { clearServerFormErrors, showServerFormErrors } from "../../../composables/serverFormErrors.js";
import { computed, ref, watch } from "vue";
import { trans } from "@i18n";
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue'
import { InformationCircleIcon } from '@heroicons/vue/20/solid'

const emits = defineEmits(['close', 'confirm', 'success', 'error', 'refresh-data'])

const props = defineProps({
    show: Boolean,
    options: Object,
    businessHourUuid: String,
});

const form$ = ref(null)
const saved = props.options.item.calendar
const calendarType = [['holiday_type', 'public_holiday_calendar']]
const types = [
    { value: 'single_date', label: trans('Single Date') },
    { value: 'date_range', label: trans('Date Range') },
    { value: 'recurring_pattern', label: trans('Recurring Pattern') },
    { value: 'public_holiday_calendar', label: trans('Public Holiday Calendar') },
]
const legacy = { us_holiday: trans('US Holiday'), ca_holiday: trans('Canadian Holiday'), uk_holiday: trans('UK Holiday') }
if (legacy[props.options.item.holiday_type]) {
    types.push({ value: props.options.item.holiday_type, label: legacy[props.options.item.holiday_type] })
}

const country = ref(saved?.country ?? null)
const region = ref(saved?.region ?? null)
const calendar = ref(null)
const calendarError = ref('')
const previewYear = ref(null)
const years = computed(() => calendar.value ? Array.from(
    { length: Math.max(0, calendar.value.last_year - calendar.value.first_year + 1) },
    (_, i) => calendar.value.first_year + i) : [])
const holidayChoices = computed(() => {
    const previous = saved?.country === country.value && saved?.region === region.value ? saved.holidays : {}
    return Object.entries({ ...previous, ...calendar.value?.names }).map(([value, label]) => ({ value, label }))
})
const preview = computed(() => (calendar.value?.dates ?? []).filter(row =>
    Number(row.date.slice(0, 4)) === previewYear.value && (form$.value?.data.mode !== 'selected'
        || form$.value?.data.holiday_ids?.includes(row.id))))

let serial = 0
async function loadCalendar() {
    const request = ++serial
    calendar.value = null
    calendarError.value = ''
    if (!country.value) return
    try {
        const { data } = await axios.post(props.options.calendar_options, {
            business_hour_uuid: props.businessHourUuid, item_uuid: props.options.item.uuid,
            country: country.value, region: region.value,
        })
        if (request !== serial) return
        calendar.value = data
        if (!years.value.includes(previewYear.value)) previewYear.value = years.value[0]
    } catch {
        if (request === serial) calendarError.value = trans('Could not load the holiday calendar.')
    }
}
watch([country, region], loadCalendar, { immediate: true })
function countryChanged(value, old, element) {
    if (value === country.value) return
    country.value = value
    region.value = null
    element.form$.update({ region: null, holiday_ids: [] })
}
function regionChanged(value, old, element) {
    if ((value || null) === region.value) return
    region.value = value || null
    element.form$.update({ holiday_ids: [] })
}

const submitForm = async (FormData, form$) => {
    clearServerFormErrors(form$);
    // Using form$.requestData will EXCLUDE conditional elements and it 
    // will submit the form as Content-Type: application/json . 
    const requestData = { ...form$.data }
    // console.log(requestData);

    delete requestData.us_holiday;
    delete requestData.ca_holiday;
    delete requestData.uk_holiday;

    // console.log(requestData);
    const api = form$.$vueform.services.axios
    if (props.options.item.uuid) return api.put(props.options.routes.update_route, requestData)
    return api.post(props.options.routes.store_route, { ...requestData, business_hour_uuid: props.businessHourUuid })
};

const handleSuccess = (response, form$) => {
    // console.log(response) // axios response
    // console.log(response.status) // HTTP status code
    // console.log(response.data) // response data

    emits('success', response.data.messages);
    emits('close');
    emits('refresh-data');
}

const handleError = (error, details, form$) => {
    form$.messageBag.clear() // clear message bag

    switch (details.type) {
        // Error occured while preparing elements (no submit happened)
        case 'prepare':
            console.log(error) // Error object

            form$.messageBag.append(trans('Could not prepare form'))
            break

        // Error occured because response status is outside of 2xx
        case 'submit':
            emits('error', error);
            console.log(error) // AxiosError object
            // console.log(error.response) // axios response
            // console.log(error.response.status) // HTTP status code
            // console.log(error.response.data) // response data

            // console.log(error.response.data.errors)


            break

        // Request cancelled (no response object)
        case 'cancel':
            console.log(error) // Error object

            form$.messageBag.append(trans('Request cancelled'))
            break

        // Some other errors happened (no response object)
        case 'other':
            console.log(error) // Error object

            form$.messageBag.append(trans('Couldn\'t submit form'))
            break
    }
}

const handleHolidayTypeChange = (newValue, oldValue, el$) => {

    if (oldValue && newValue && newValue !== oldValue) {
        el$.form$.clear()
        el$.form$.update({
            holiday_type: newValue, mode: 'all'
        })
    }

}

const handleUSHolidayUpdate = (newValue, oldValue, el$) => {

    if (newValue?.value && newValue !== oldValue) {

        // find the holiday whose value matches newValue
        const match = usHolidays.find(h =>
            h.value.mon === newValue.value.mon
            && h.value.mday === newValue.value.mday
            && h.value.mweek === newValue.value.mweek
            && h.value.wday === newValue.value.wday
        );

        // pull its label (or fall back to an empty string)
        const label = match?.label ?? '';

        el$.form$.update({
            mday: newValue.value.mday,
            mon: newValue.value.mon,
            mweek: newValue.value.mweek,
            wday: newValue.value.wday,
            description: label,
        })
    }

}

const handleCAHolidayUpdate = (newValue, oldValue, el$) => {
    if (newValue?.value && newValue !== oldValue) {
        // find the holiday whose value matches newValue
        const match = caHolidays.find(h =>
            h.value.mon === newValue.value.mon
            && h.value.mday === newValue.value.mday
            && h.value.mweek === newValue.value.mweek
            && h.value.wday === newValue.value.wday
        );

        // pull its label (or fall back to an empty string)
        const label = match?.label ?? '';

        el$.form$.update({
            mday: newValue.value.mday,
            mon: newValue.value.mon,
            mweek: newValue.value.mweek,
            wday: newValue.value.wday,
            description: label,
        })
    }
}

const handleUKHolidayUpdate = (newValue, oldValue, el$) => {
    if (newValue?.value && newValue !== oldValue) {
        // find the holiday whose value matches newValue
        const match = ukHolidays.find(h =>
            h.value.mon === newValue.value.mon
            && h.value.mday === newValue.value.mday
            && h.value.mweek === newValue.value.mweek
            && h.value.wday === newValue.value.wday
        );

        // pull its label (or fall back to an empty string)
        const label = match?.label ?? '';

        el$.form$.update({
            mday: newValue.value.mday,
            mon: newValue.value.mon,
            mweek: newValue.value.mweek,
            wday: newValue.value.wday,
            description: label,
        })
    }
}


// Month (1=Jan … 12=Dec)
const monthOptions = [
    { value: '1', label: trans('January') },
    { value: '2', label: trans('February') },
    { value: '3', label: trans('March') },
    { value: '4', label: trans('April') },
    { value: '5', label: trans('May') },
    { value: '6', label: trans('June') },
    { value: '7', label: trans('July') },
    { value: '8', label: trans('August') },
    { value: '9', label: trans('September') },
    { value: '10', label: trans('October') },
    { value: '11', label: trans('November') },
    { value: '12', label: trans('December') },
];

// Day of Month (1–31)
const dayOfMonthOptions = Array.from({ length: 31 }, (_, i) => ({
    value: String(i + 1),
    label: String(i + 1),
}));

// Week of Year (1–53)
const weekOfYearOptions = Array.from({ length: 53 }, (_, i) => ({
    value: String(i + 1),
    label: String(i + 1),
}));

// Week of Month (1=first … 5=fifth, 6=last)
const weekOfMonthOptions = [
    { value: '1', label: trans('1 (First)') },
    { value: '2', label: trans('2 (Second)') },
    { value: '3', label: trans('3 (Third)') },
    { value: '4', label: trans('4 (Fourth)') },
    { value: '5', label: trans('5 (Fifth)') },
    { value: '6', label: trans('6 (Last)') },
];

// Day of Week (1=Sunday … 7=Saturday)
const dayOfWeekOptions = [
    { value: '1', label: trans('Sunday') },
    { value: '2', label: trans('Monday') },
    { value: '3', label: trans('Tuesday') },
    { value: '4', label: trans('Wednesday') },
    { value: '5', label: trans('Thursday') },
    { value: '6', label: trans('Friday') },
    { value: '7', label: trans('Saturday') },
];

const usHolidays = [
    {
        label: trans("New Year's Eve (December 31)"),
        value: { mon: "12", wday: "", mday: "31", mweek: "" }
    },
    {
        label: trans("New Year's Day (January 1)"),
        value: { mon: "1", wday: "", mday: "1", mweek: "" }
    },
    {
        label: trans("Martin Luther King Jr. Day (3rd Monday in January)"),
        value: { mon: "1", wday: "2", mday: "15-21", mweek: "" }
    },
    {
        label: trans("Valentine's Day (February 14)"),
        value: { mon: "2", wday: "", mday: "14", mweek: "" }
    },
    {
        label: trans("Presidents' Day (3rd Monday in February)"),
        value: { mon: "2", wday: "2", mday: "15-21", mweek: "" }
    },
    {
        label: trans("St. Patrick's Day (March 17)"),
        value: { mon: "3", wday: "", mday: "17", mweek: "" }
    },
    {
        label: trans("Memorial Day (last Monday in May)"),
        value: { mon: "5", wday: "2", mday: "25-31", mweek: "" }
    },
    {
        label: trans("Juneteenth (June 19)"),
        value: { mon: "6", wday: "", mday: "19", mweek: "" }
    },
    {
        label: trans("Independence Day (July 4)"),
        value: { mon: "7", wday: "", mday: "4", mweek: "" }
    },
    {
        label: trans("Labor Day (1st Monday in September)"),
        value: { mon: "9", wday: "2", mday: "1-7", mweek: "" }
    },
    {
        label: trans("Columbus Day (2nd Monday in October)"),
        value: { mon: "10", wday: "2", mday: "8-14", mweek: "" }
    },
    {
        label: trans("Halloween (October 31)"),
        value: { mon: "10", wday: "", mday: "31", mweek: "" }
    },
    {
        label: trans("Veterans Day (November 11)"),
        value: { mon: "11", wday: "", mday: "11", mweek: "" }
    },
    {
        label: trans("Thanksgiving Day (4th Thursday in November)"),
        value: { mon: "11", wday: "5", mday: "22-28", mweek: "" }
    },
    {
        label: trans("Black Friday (4th Friday in November)"),
        value: { mon: "11", wday: "6", mday: "23-29", mweek: "" }
    },
    {
        label: trans("Christmas Eve (December 24)"),
        value: { mon: "12", wday: "", mday: "24", mweek: "" }
    },
    {
        label: trans("Christmas Day (December 25)"),
        value: { mon: "12", wday: "", mday: "25", mweek: "" }
    },
    {
        label: trans("Mother's Day (2nd Sunday in May)"),
        value: { mon: "5", wday: "1", mday: "8-14", mweek: "" }
    },
    {
        label: trans("Father's Day (3rd Sunday in June)"),
        value: { mon: "6", wday: "1", mday: "15-21", mweek: "" }
    }
];

const caHolidays = [
    {
        label: trans("New Year's Day (January 1)"),
        value: { mon: "1", wday: "", mday: "1", mweek: "" }
    },
    {
        label: trans("Family Day (3rd Monday in February)"),
        value: { mon: "2", wday: "2", mday: "15-21", mweek: "" }
    },
    {
        label: trans("Good Friday (Friday before Easter Sunday)"),
        value: { mon: "4", wday: "6", mday: "2-8", mweek: "" }
    },
    {
        label: trans("Easter Monday (Monday after Easter Sunday)"),
        value: { mon: "4", wday: "2", mday: "1-7", mweek: "" }
    },
    {
        label: trans("Victoria Day (Last Monday before May 25)"),
        value: { mon: "5", wday: "2", mday: "18-24", mweek: "" }
    },
    {
        label: trans("Canada Day (July 1)"),
        value: { mon: "7", wday: "", mday: "1", mweek: "" }
    },
    {
        label: trans("Civic Holiday (First Monday in August)"),
        value: { mon: "8", wday: "2", mday: "1-7", mweek: "" }
    },
    {
        label: trans("Labour Day (First Monday in September)"),
        value: { mon: "9", wday: "2", mday: "1-7", mweek: "" }
    },
    {
        label: trans("National Day for Truth and Reconciliation (September 30)"),
        value: { mon: "9", wday: "", mday: "30", mweek: "" }
    },
    {
        label: trans("Thanksgiving Day (Second Monday in October)"),
        value: { mon: "10", wday: "2", mday: "8-14", mweek: "" }
    },
    {
        label: trans("Remembrance Day (November 11)"),
        value: { mon: "11", wday: "", mday: "11", mweek: "" }
    },
    {
        label: trans("Christmas Day (December 25)"),
        value: { mon: "12", wday: "", mday: "25", mweek: "" }
    },
    {
        label: trans("Boxing Day (December 26)"),
        value: { mon: "12", wday: "", mday: "26", mweek: "" }
    },
    // Additional observances
    {
        label: trans("St. Patrick's Day (March 17)"),
        value: { mon: "3", wday: "", mday: "17", mweek: "" }
    },
    {
        label: trans("Mother's Day (Second Sunday in May)"),
        value: { mon: "5", wday: "1", mday: "8-14", mweek: "" }
    },
    {
        label: trans("Father's Day (Third Sunday in June)"),
        value: { mon: "6", wday: "1", mday: "15-21", mweek: "" }
    },
    {
        label: trans("Halloween (October 31)"),
        value: { mon: "10", wday: "", mday: "31", mweek: "" }
    }
];

const ukHolidays = [
    {
        label: trans("New Year's Day (January 1)"),
        value: { mon: "1", wday: "", mday: "1", mweek: "" }
    },
    {
        label: trans("May Day (First Monday in May)"),
        value: { mon: "5", wday: "2", mday: "1-7", mweek: "" }
    },
    {
        label: trans("Spring Bank Holiday (Last Monday in May)"),
        value: { mon: "5", wday: "2", mday: "25-31", mweek: "" }
    },
    {
        label: trans("August Bank Holiday (Last Monday in August)"),
        value: { mon: "8", wday: "2", mday: "25-31", mweek: "" }
    },
    {
        label: trans("August Bank Holiday (First Monday in August; Scotland Only)"),
        value: { mon: "8", wday: "2", mday: "1-7", mweek: "" }
    },
    {
        label: trans("Christmas Day (December 25)"),
        value: { mon: "12", wday: "", mday: "25", mweek: "" }
    },
    {
        label: trans("Boxing Day (December 26)"),
        value: { mon: "12", wday: "", mday: "26", mweek: "" }
    },
    // Additional observances
    {
        label: trans("St. Patrick's Day (March 17)"),
        value: { mon: "3", wday: "", mday: "17", mweek: "" }
    },
    {
        label: trans("St. Andrew's Day (November 30)"),
        value: { mon: "11", wday: "", mday: "30", mweek: "" }
    },
    {
        label: trans("Mother's Day (Second Sunday in May)"),
        value: { mon: "5", wday: "1", mday: "8-14", mweek: "" }
    },
    {
        label: trans("Father's Day (Third Sunday in June)"),
        value: { mon: "6", wday: "1", mday: "15-21", mweek: "" }
    },
    {
        label: trans("Halloween (October 31)"),
        value: { mon: "10", wday: "", mday: "31", mweek: "" }
    }
];

</script>
<style>
div[data-lastpass-icon-root] {
    display: none !important
}

div[data-lastpass-root] {
    display: none !important
}
</style>

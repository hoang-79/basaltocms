<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useAutosave } from '../../components/autosave';
import Button from '../../components/Button.vue';
import Card from '../../components/Card.vue';
import { controlClasses } from '../../components/control';
import Field from '../../components/Field.vue';
import Notice from '../../components/Notice.vue';
import PageHeader from '../../components/PageHeader.vue';
import Toggle from '../../components/Toggle.vue';
import { t } from '../../i18n';
import type { BackendProps } from '../../types';

/**
 * Verwaltung › Sites › Formularschutz Echto: Site-Schlüssel und Secret aus dem Konto bei Echto. Das Secret kommt nie
 * zurück an den Browser — die Seite weiss nur, ob eines gespeichert ist; leer gelassen bleibt es. Welche Formulare
 * Echto prüft, steht im Formular selbst (`spam: honeypot, timing, echto`); die Liste zeigt es nur an.
 */
type Connection = {
    configured: boolean;
    enabled: boolean;
    endpoint: string;
    site_key: string | null;
    has_secret: boolean;
    updated_at: string | null;
};

const props = defineProps<{
    site: { id: number; name: string; handle: string };
    connection: Connection;
    forms: { handle: string; label: string; echto: boolean }[];
    update_url: string;
    destroy_url: string;
    back_url: string;
}>();

const page = usePage<BackendProps>();
const siteName = computed(
    () => page.props.backend.site?.name ?? page.props.backend.name,
);

type EchtoForm = {
    enabled: boolean;
    endpoint: string;
    site_key: string;
    secret: string;
};

const form = useForm<EchtoForm>({
    enabled: props.connection.enabled,
    endpoint: props.connection.endpoint,
    site_key: props.connection.site_key ?? '',
    secret: '',
});

/**
 * Speichert selbst: der Schalter sofort; Adresse, Site-Schlüssel und Secret beim Verlassen (Enter), weil ein halber
 * Wert jedes geschützte Formular sperren würde. Neu eingerichtet wird erst mit Site-Schlüssel und Secret.
 */
const save = useAutosave(form, {
    url: props.update_url,
    onLeave: ['endpoint', 'site_key', 'secret'],
    only: ['errors', 'connection'],
    labels: {
        enabled: t('Formularschutz Echto'),
        endpoint: t('Adresse des Prüfdienstes'),
        site_key: t('Site-Schlüssel'),
        secret: t('Secret'),
    },
    enabled: () =>
        props.connection.configured ||
        (form.site_key.trim() !== '' && form.secret.trim() !== ''),
    onSaved: () => {
        if (form.secret !== '') {
            form.secret = '';
            save.rebase();
        }
    },
});

const protectedForms = computed(() => props.forms.filter((f) => f.echto));
const otherForms = computed(() => props.forms.filter((f) => !f.echto));

function remove(): void {
    if (
        !window.confirm(
            t(
                'Formularschutz Echto für diese Site entfernen? Site-Schlüssel und Secret sind danach weg.',
            ),
        )
    ) {
        return;
    }
    router.delete(props.destroy_url, { preserveScroll: true });
}

const secretClasses = (error: boolean): string =>
    controlClasses({ error, mono: true });
</script>

<template>
    <Head :title="$t('Formularschutz Echto')" />
    <PageHeader
        :title="$t('Formularschutz Echto')"
        :crumb="
            $t(':site › Verwaltung › Sites › :name', {
                site: siteName,
                name: site.name,
            })
        "
    >
        <template #lead>
            {{
                $t(
                    'Echto prüft beim Absenden, ob ein Mensch das Formular abschickt — ohne Rätsel und ohne Cookies. Zu Echto gehen ein Token, die Kennung des Formulars, die IP-Adresse und der Browser, nie der Inhalt.',
                )
            }}
        </template>
        <template #actions>
            <Link
                :href="back_url"
                class="inline-flex items-center justify-center rounded-md border border-ash bg-white px-[13px] py-2 text-[13px] leading-tight font-semibold whitespace-nowrap text-basalt hover:bg-paper"
                >{{ $t('Zurück zur Site') }}</Link
            >
        </template>
    </PageHeader>

    <div class="grid gap-4 lg:grid-cols-2">
        <Card
            :title="$t('Verbindung')"
            :status="
                connection.configured
                    ? connection.enabled
                        ? 'success'
                        : 'warning'
                    : null
            "
            :sub="
                connection.configured
                    ? connection.enabled
                        ? $t('eingeschaltet · geändert :date', {
                              date: connection.updated_at ?? '',
                          })
                        : $t(
                              'ausgeschaltet — kein Formular wird bei Echto geprüft',
                          )
                    : $t('nicht eingerichtet')
            "
        >
            <form novalidate @submit.prevent="save.flush()">
                <div class="mb-2.5 flex items-center gap-2.5">
                    <Toggle
                        v-model="form.enabled"
                        :label="$t('Formularschutz Echto')"
                    />
                    <span class="text-[12.5px]">{{
                        form.enabled ? $t('Eingeschaltet') : $t('Ausgeschaltet')
                    }}</span>
                </div>
                <Field
                    v-model="form.site_key"
                    :label="$t('Site-Schlüssel')"
                    mono
                    required
                    autocomplete="off"
                    placeholder="site_…"
                    :error="form.errors.site_key"
                    :saved="save.saved('site_key')"
                    :waiting="save.waiting('site_key')"
                    v-bind="save.leave('site_key')"
                    :help="
                        $t(
                            'Öffentlich, steht im Widget. Im Konto bei Echto unter «Websites».',
                        )
                    "
                />
                <Field
                    :label="$t('Secret')"
                    :error="form.errors.secret"
                    :saved="save.saved('secret')"
                    :waiting="save.waiting('secret')"
                    v-bind="save.leave('secret')"
                    :help="
                        connection.has_secret
                            ? $t(
                                  'Gespeichert und verschlüsselt — leer lassen, um es zu behalten.',
                              )
                            : $t(
                                  'Wird verschlüsselt gespeichert und nie wieder angezeigt.',
                              )
                    "
                >
                    <template #default="{ id, invalid, describedby }">
                        <input
                            :id="id"
                            v-model="form.secret"
                            type="password"
                            autocomplete="new-password"
                            spellcheck="false"
                            :placeholder="
                                connection.has_secret
                                    ? '••••••••'
                                    : 'echto_sk_…'
                            "
                            :class="secretClasses(invalid)"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedby"
                        />
                    </template>
                </Field>
                <Field
                    v-model="form.endpoint"
                    :label="$t('Adresse des Prüfdienstes')"
                    mono
                    required
                    autocomplete="off"
                    placeholder="https://app.echto.ch"
                    :error="form.errors.endpoint"
                    :saved="save.saved('endpoint')"
                    :waiting="save.waiting('endpoint')"
                    v-bind="save.leave('endpoint')"
                    :help="
                        $t('Nur ändern, wenn Echto eine andere Adresse nennt.')
                    "
                />

                <p
                    v-if="
                        !connection.configured &&
                        save.status.value === 'pending'
                    "
                    class="mt-3 text-[12px] text-basalt-light"
                >
                    {{
                        $t(
                            'Noch nicht gespeichert — es speichert sich, sobald alle Pflichtangaben stehen.',
                        )
                    }}
                </p>
                <div
                    v-if="connection.configured"
                    class="mt-3.5 flex flex-wrap items-center gap-2"
                >
                    <Button variant="link" class="ml-auto" @click="remove">{{
                        $t('Entfernen')
                    }}</Button>
                </div>
            </form>
        </Card>

        <Card :title="$t('Formulare')">
            <p class="mb-2 text-[12.5px]">
                {{
                    $t(
                        'Echto prüft ein Formular, wenn es im Formular verlangt ist: «spam: honeypot, timing, echto». Köderfeld, Zeit-Token und Prüfung im Browser bleiben immer an.',
                    )
                }}
            </p>
            <Notice v-if="forms.length === 0" tone="grey">{{
                $t('Diese Site hat noch keine Formulare.')
            }}</Notice>
            <ul v-else class="m-0 list-none p-0">
                <li
                    v-for="item in [...protectedForms, ...otherForms]"
                    :key="item.handle"
                    class="flex flex-wrap items-center justify-between gap-x-2 border-t border-ash-light py-1.5 first:border-t-0"
                >
                    <span class="min-w-0"
                        >{{ item.label }}
                        <code
                            class="font-mono text-[11.5px] text-basalt-light"
                            >{{ item.handle }}</code
                        ></span
                    >
                    <span class="text-[12px]">{{
                        item.echto ? $t('mit Echto') : $t('ohne Echto')
                    }}</span>
                </li>
            </ul>
        </Card>
    </div>
</template>

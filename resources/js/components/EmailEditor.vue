<script setup lang="ts">
import { useHttp, usePage } from '@inertiajs/vue3';
import grapesjs from 'grapesjs';
import type { Block, Component, ComponentDefinition, Editor } from 'grapesjs';
import editorEs from 'grapesjs/locale/es.mjs';
import mjmlModule from 'grapesjs-mjml';
import mjmlEsModule from 'grapesjs-mjml/locale/es';
import { Monitor, Redo2, Smartphone, Undo2 } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import 'grapesjs/dist/css/grapes.min.css';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { index as images, store as storeImage } from '@/routes/images';
import type { EmailImage, EmailVariables } from '@/types';

// Old packages: the bundler puts their default export one level deeper.
const unwrap = <T extends object>(module: T): T =>
    'default' in module ? (module.default as T) : module;
const mjmlPlugin = unwrap(mjmlModule);
const mjmlEs = unwrap(mjmlEsModule);

/** The visual editor. The server checks and compiles whatever it returns. */
const props = defineProps<{ mjml: string; variables: EmailVariables }>();
const emit = defineEmits<{ change: [] }>();

const page = usePage();
const team = page.props.currentTeam!.slug;
const canvas = useTemplateRef('canvas');
const blocks = useTemplateRef('blocks');
const styles = useTemplateRef('styles');
const traits = useTemplateRef('traits');
const tab = ref<'blocks' | 'design'>('blocks');
const device = ref<'Desktop' | 'Mobile portrait'>('Desktop');
const uploadError = ref('');
let editor: Editor | null = null;

const library = useHttp<Record<string, never>, EmailImage[]>({});
const upload = useHttp<{ file: File | null }, EmailImage>({ file: null });

const asset = ({ src, name, width, height }: EmailImage) => ({
    type: 'image',
    src,
    name,
    width,
    height,
});

async function uploadImages(event: DragEvent | Event) {
    const files =
        (event as DragEvent).dataTransfer?.files ??
        (event.target as HTMLInputElement).files;
    uploadError.value = '';

    for (const file of files ?? []) {
        upload.file = file;

        try {
            await upload.submit(storeImage(team), {
                onSuccess: (image) => editor?.Assets.add(asset(image)),
                onError: (errors) =>
                    (uploadError.value = Object.values(errors)[0] ?? ''),
            });
        } catch {
            uploadError.value ||= t('The image could not be uploaded.');
        }
    }
}

onMounted(() => {
    editor = grapesjs.init({
        container: canvas.value!,
        height: '100%',
        width: 'auto',
        storageManager: false,
        // Neither statistics nor icons are requested from other servers.
        telemetry: false,
        cssIcons: '',
        panels: { defaults: [] },
        blockManager: {
            // Dragging is not possible with a keyboard, and hard on a tablet.
            appendOnClick: addBlock,
            appendTo: blocks.value!,
        },
        styleManager: { appendTo: styles.value! },
        traitManager: { appendTo: traits.value! },
        assetManager: { uploadFile: uploadImages, upload: 'custom' },
        i18n: {
            locale: page.props.locale,
            detectLocale: false,
            messagesAdd: { es: { ...editorEs, ...mjmlEs } },
        },
        plugins: [
            (instance) =>
                mjmlPlugin(instance, {
                    blocks: [
                        'mj-1-column',
                        'mj-2-columns',
                        'mj-3-columns',
                        'mj-text',
                        'mj-button',
                        'mj-image',
                        'mj-divider',
                        'mj-spacer',
                    ],
                    useCustomTheme: false,
                    fonts: {},
                }),
        ],
    });

    editor.Panels.getPanels().reset();
    editor.RichTextEditor.add('variable', {
        icon: variablePicker(),
        event: 'change',
        result: (rte, action) => {
            const select = (action as unknown as { btn: HTMLElement }).btn
                .firstChild as HTMLSelectElement;

            if (select.value) {
                rte.insertHTML(`{{${select.value}}}`);
                select.value = '';
            }
        },
        attributes: { title: t('Insert contact data') },
    });

    editor.setComponents(props.mjml);
    editor.on('component:selected', (component: Component) => {
        tab.value = 'design';
        // Useless in an email: the server removes them.
        component.removeTrait(['id', 'title']);
    });
    editor.on('component:deselected', () => (tab.value = 'blocks'));
    editor.on('load', () => {
        editor?.UndoManager.clear();
        editor?.on('update', () => emit('change'));
    });

    void library.submit(images(team), {
        onSuccess: (result) => editor?.Assets.add(result.map(asset)),
    });
});

onBeforeUnmount(() => editor?.destroy());

/** After what is selected, or at the end. */
function addBlock(block: Block, instance: Editor) {
    const isRow =
        block.getId().endsWith('column') || block.getId().endsWith('columns');
    const type = isRow ? 'mj-section' : 'mj-column';
    const selected = instance.getSelected();
    const near = selected?.is(type) ? selected : selected?.closestType(type);
    const root = instance.getWrapper()!;
    const parent = isRow
        ? root.findType('mj-body')[0]
        : (near ?? root.findType('mj-column').at(-1));
    const [added] =
        parent?.append(block.getContent() as ComponentDefinition, {
            at: isRow && near ? near.index() + 1 : undefined,
        }) ?? [];

    if (added) {
        instance.select(added, { scroll: true });

        if (added.is('mj-image')) {
            instance.runCommand('open-assets', { target: added });
        }
    }
}

function variablePicker(): string {
    const select = document.createElement('select');
    select.className = 'email-variable';
    select.add(new Option(t('Insert contact data'), ''));

    for (const [key, label] of Object.entries(props.variables)) {
        select.add(new Option(label, key));
    }

    return select.outerHTML;
}

function setDevice(name: typeof device.value) {
    device.value = name;
    editor?.setDevice(name);
}

async function getMjml(): Promise<string> {
    // Includes the text that is still being typed.
    const view = editor?.getEditing()?.view as
        | { syncContent?: () => Promise<void> }
        | undefined;
    await view?.syncContent?.();

    return editor?.getHtml() ?? props.mjml;
}

defineExpose({ getMjml });
</script>

<template>
    <div
        class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border bg-card md:flex-row"
    >
        <div class="flex min-h-0 min-w-0 flex-1 flex-col">
            <div class="flex items-center gap-1 border-b p-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="t('Undo')"
                    :title="t('Undo')"
                    @click="editor?.UndoManager.undo()"
                >
                    <Undo2 />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="t('Redo')"
                    :title="t('Redo')"
                    @click="editor?.UndoManager.redo()"
                >
                    <Redo2 />
                </Button>
                <span class="flex-1" />
                <Button
                    type="button"
                    :variant="device === 'Desktop' ? 'secondary' : 'ghost'"
                    size="icon"
                    :aria-label="t('Computer')"
                    :title="t('Computer')"
                    @click="setDevice('Desktop')"
                >
                    <Monitor />
                </Button>
                <Button
                    type="button"
                    :variant="
                        device === 'Mobile portrait' ? 'secondary' : 'ghost'
                    "
                    size="icon"
                    :aria-label="t('Phone')"
                    :title="t('Phone')"
                    @click="setDevice('Mobile portrait')"
                >
                    <Smartphone />
                </Button>
            </div>
            <p
                v-if="uploadError"
                role="alert"
                class="p-2 text-sm text-destructive-foreground"
            >
                {{ uploadError }}
            </p>
            <div class="email-editor min-h-0 flex-1">
                <div ref="canvas" />
            </div>
        </div>
        <aside
            class="email-editor flex h-64 shrink-0 flex-col overflow-y-auto border-t md:h-auto md:w-72 md:border-t-0 md:border-l"
        >
            <div class="flex border-b text-sm" role="tablist">
                <button
                    v-for="item in [
                        { key: 'blocks' as const, label: t('Add') },
                        { key: 'design' as const, label: t('Edit') },
                    ]"
                    :key="item.key"
                    type="button"
                    role="tab"
                    :aria-selected="tab === item.key"
                    class="flex-1 p-2 font-medium text-muted-foreground aria-selected:border-b-2 aria-selected:border-primary aria-selected:text-foreground"
                    @click="tab = item.key"
                >
                    {{ item.label }}
                </button>
            </div>
            <div v-show="tab === 'blocks'" ref="blocks" />
            <div v-show="tab === 'design'">
                <div ref="traits" />
                <div ref="styles" />
            </div>
        </aside>
    </div>
</template>

<style>
.email-editor {
    --gjs-primary-color: var(--background);
    --gjs-secondary-color: var(--foreground);
    --gjs-tertiary-color: #1f45b8;
    --gjs-quaternary-color: #1f45b8;
    --gjs-main-font: inherit;
    --gjs-font-size: 0.8rem;
    --gjs-canvas-top: 0;
    --gjs-left-width: 0;
}

.email-editor .gjs-cv-canvas {
    width: 100%;
    height: 100%;
}

.email-variable {
    max-width: 9rem;
    background: transparent;
    color: inherit;
}

.gjs-rte-action:has(.email-variable) {
    width: auto;
    padding: 0 6px;
}

.email-variable option {
    color: #111827;
}

/* Images are deleted from the templates page, which explains the effect. */
.email-editor [data-toggle='asset-remove'],
.gjs-am-asset .gjs-am-close {
    display: none;
}
</style>

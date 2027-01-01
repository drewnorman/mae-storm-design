import { registerBlockType } from '@wordpress/blocks';
import { InnerBlocks, InspectorControls, MediaUpload, MediaUploadCheck, useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import { createPortal, useEffect, useState } from '@wordpress/element';
import { Button, Disabled, FocalPointPicker, PanelBody, SelectControl, TextControl, TextareaControl, ToggleControl } from '@wordpress/components';
import { store as coreStore, useEntityProp, useEntityRecords } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel, store as editorStore } from '@wordpress/editor';
import { registerPlugin } from '@wordpress/plugins';
import { ServerSideRender } from '@wordpress/server-side-render';

const config = window.maeDesignEditor;
const namespace = 'mae-storm-design/';
const textBlocks = ['core/heading', 'core/paragraph', 'core/buttons', 'core/list'];
const containers = {
  section: {},
  layout: {},
  cards: {
    allowedBlocks: [namespace + 'card'],
    template: [[namespace + 'card'], [namespace + 'card'], [namespace + 'card']],
  },
  card: { allowedBlocks: textBlocks, template: [['core/heading', { level: 3 }], ['core/paragraph']] },
  'content-media-split': {
    allowedBlocks: [namespace + 'section', namespace + 'media', namespace + 'layout'],
    template: [[namespace + 'section', {}, [['core/heading'], ['core/paragraph']]], [namespace + 'media', { slot: 'half' }]],
  },
  callout: { allowedBlocks: textBlocks, template: [['core/heading'], ['core/paragraph'], ['core/buttons']] },
};

const surfaces = [['', 'Default'], ['brand', 'Case study brand'], ['muted', 'Muted'], ['newsletter', 'Newsletter']];
const gaps = [['', 'Standard'], ['compact', 'Compact'], ['roomy', 'Roomy']];
const options = {
  section: { surface: surfaces, alignment: [['', 'Left'], ['center', 'Center']], width: [['', 'Standard'], ['compact', 'Compact'], ['narrow', 'Narrow'], ['bleed', 'Full width']] },
  layout: { variant: [['equal', 'Two columns'], ['wide-first', 'Two columns, wider first column'], ['three', 'Three columns'], ['logos', 'Logo row'], ['stack', 'Stack']], gap: gaps, alignItems: [['', 'Center'], ['start', 'Top']] },
  cards: { variant: [['services', 'Services'], ['numbered', 'Numbered steps']] },
  'content-media-split': { variant: [['content-first', 'Content first'], ['media-first', 'Media first'], ['asymmetric', 'Media first, wide media']], surface: surfaces, gap: gaps, padding: [['', 'Standard'], ['roomy', 'Roomy']] },
  callout: { variant: [['light', 'Light'], ['stories', 'Stories']] },
  media: {
    slot: [['full', 'Full width'], ['half', 'Half width'], ['third', 'Third width'], ['logo', 'Logo']],
    displayWidth: [['', 'Default'], ['small', 'Small (210 px)'], ['medium', 'Medium (441 px)'], ['large', 'Large (512 px)']],
    crop: [['', 'Original proportions'], ['landscape', 'Landscape (1.9:1)'], ['wide', 'Wide (2.34:1)']],
  },
  'palette-comparison': { presentation: [['swatches', 'Editable swatches'], ['artwork', 'Uploaded artwork']] },
};
const optionLabels = { gap: 'Gap', alignItems: 'Vertical alignment', displayWidth: 'Maximum image width', crop: 'Image crop', presentation: 'Display as' };

function previewClasses(slug, { variant, alignment, carousel, expandable, width, surface, gap, alignItems, padding, keepColumns, slot, displayWidth, crop, outset }) {
  return [
    `mae-${slug}`,
    variant && `mae-${slug}--${variant}`,
    alignment === 'center' && 'mae-centered',
    carousel && variant === 'equal' && 'mae-carousel',
    expandable && 'mae-media--expandable',
    width && `mae-section--${width}`,
    surface && `mae-surface--${surface}`,
    gap && `mae-gap--${gap}`,
    alignItems && `mae-align--${alignItems}`,
    padding && `mae-padding--${padding}`,
    keepColumns && 'mae-layout--keep-columns',
    slot === 'logo' && 'mae-media--logo',
    displayWidth && `mae-media-width--${displayWidth}`,
    crop && `mae-media--crop mae-media-crop--${crop}`,
    outset && 'mae-media--outset',
  ].filter(Boolean).join(' ');
}

function Choices({ label, value, choices, onChange }) {
  return <SelectControl label={label} value={value} options={choices.map(([value, label]) => ({ value, label }))} onChange={onChange} />;
}

function ImagePicker({ label, id, onChange, showImage = true }) {
  const image = useSelect((select) => id ? select(coreStore).getEntityRecord('postType', 'attachment', id) : null, [id]);
  return <div className="mae-image-picker">
    {showImage && image && <img src={image.media_details?.sizes?.medium?.source_url || image.source_url} alt={image.alt_text || ''} />}
    <MediaUploadCheck>
      <MediaUpload allowedTypes={['image']} value={id || undefined} onSelect={(item) => onChange(item.id)}
        render={({ open }) => <Button variant="secondary" onClick={open}>{id ? `Replace ${label}` : `Select ${label}`}</Button>} />
    </MediaUploadCheck>
    {!!id && <Button variant="tertiary" onClick={() => onChange(0)}>Remove image</Button>}
  </div>;
}

function MediaPreview({ attributes, set }) {
  const { mediaId, crop, focalPoint } = attributes;
  const image = useSelect((select) => mediaId ? select(coreStore).getEntityRecord('postType', 'attachment', mediaId) : null, [mediaId]);
  const src = image?.source_url;
  return <>
    {src && <figure className={previewClasses('media', attributes)} style={{ '--media-position': `${focalPoint.x * 100}% ${focalPoint.y * 100}%` }}>
      {attributes.expandable
        ? <div className="mae-expand"><img src={src} alt={image.alt_text || ''} /><span>{attributes.expandLabel.trim() || 'View full image'}</span></div>
        : <img src={src} alt={image.alt_text || ''} />}
    </figure>}
    {src && crop && <InspectorControls><PanelBody title="Crop focal point">
      <FocalPointPicker url={src} value={focalPoint} onChange={set('focalPoint')} />
    </PanelBody></InspectorControls>}
    {mediaId ? <InspectorControls><PanelBody title="Image">
      <ImagePicker label="image" id={mediaId} onChange={set('mediaId')} />
    </PanelBody></InspectorControls> : <ImagePicker label="image" id={mediaId} onChange={set('mediaId')} />}
  </>;
}

function ContainerPreview({ slug, attributes, props, controls }) {
  const grid = slug === 'layout' || slug === 'content-media-split';
  const inner = useInnerBlocksProps(props, {
    ...containers[slug],
    renderAppender: grid ? InnerBlocks.ButtonBlockAppender : undefined,
  });
  const bar = (slug === 'callout' && attributes.variant === 'light') || /\b(mae|design)-services\b/.test(attributes.className || '');
  return <div {...inner}>
    {controls}
    {inner.children}
    {bar && <span className="mae-gradient-bar" aria-hidden="true" />}
    {attributes.carousel && attributes.variant === 'equal' && <>
      <span className="mae-carousel__arrow" aria-hidden="true" />
      <span className="mae-carousel__arrow" aria-hidden="true" />
    </>}
  </div>;
}

function Palette({ label, imageId, onImageChange, swatches, onChange, presentation }) {
  if (presentation === 'artwork') {
    return <fieldset><legend>{label}</legend>
      <ImagePicker label={`${label.toLowerCase()} artwork`} id={imageId} onChange={onImageChange} />
    </fieldset>;
  }
  return <fieldset>
    <legend>{label}</legend>
    {swatches.map((swatch, index) => {
      const update = (patch) => onChange(swatches.map((item, position) => position === index ? { ...item, ...patch } : item));
      return <div key={index} className="mae-editor-row">
        <TextControl label={`Swatch ${index + 1} label`} value={swatch.label} onChange={(label) => update({ label })} />
        <TextControl label="Hex color" value={swatch.color} onChange={(color) => update({ color })} />
        <TextControl label="CMYK (optional)" value={swatch.cmyk || ''} onChange={(cmyk) => update({ cmyk })}
          help="Enter the four values from the print palette. RGB is calculated from the hex color." />
        <Button isDestructive variant="tertiary" onClick={() => onChange(swatches.filter((_, position) => position !== index))}>Remove swatch</Button>
      </div>;
    })}
    <Button variant="secondary" onClick={() => onChange([...swatches, { color: '#ffffff', label: '' }])}>Add swatch</Button>
  </fieldset>;
}

function Collection({ items, onChange }) {
  const { records, hasResolved } = useEntityRecords('postType', 'mae_case_study', { per_page: 100, status: ['publish', 'draft', 'private', 'pending', 'future'], context: 'edit' });
  const choices = [['0', hasResolved ? 'Choose a case study' : 'Loading case studies…'], ...(records || []).map((post) => [String(post.id), `${post.title.raw || '(Untitled)'}${post.status === 'publish' ? '' : ` (${post.status})`}`])];
  const reorder = (from, to) => {
    const reordered = [...items];
    const [item] = reordered.splice(from, 1);
    reordered.splice(to, 0, item);
    onChange(reordered);
  };
  return <div>
    {items.map((item, index) => {
      const update = (patch) => onChange(items.map((current, position) => position === index ? { ...current, ...patch } : current));
      return <fieldset key={index} className="mae-editor-row">
        <legend>Case study {index + 1}</legend>
        <Choices label="Case study" value={String(item.id)} choices={choices} onChange={(id) => update({ id: Number(id) })} />
        {Object.entries({ lead: 'Lead-in', title: 'Card title', summary: 'Card summary', labels: 'Labels (comma separated)' }).map(([key, label]) =>
          <TextControl key={key} label={label} value={item[key] || ''} onChange={(value) => update({ [key]: value })} />)}
        <Button disabled={index === 0} onClick={() => reorder(index, index - 1)}>Move up</Button>
        <Button disabled={index === items.length - 1} onClick={() => reorder(index, index + 1)}>Move down</Button>
        <Button isDestructive onClick={() => onChange(items.filter((_, position) => position !== index))}>Remove case study</Button>
      </fieldset>;
    })}
    <Button variant="secondary" onClick={() => onChange([...items, { id: 0 }])}>Add case study</Button>
  </div>;
}

function EditBlock({ slug, title, attributes, setAttributes }) {
  const classes = slug in containers ? previewClasses(slug, attributes) : '';
  const props = useBlockProps({ className: `mae-editor-block mae-editor-${slug} ${classes}` });
  const set = (key) => (value) => setAttributes({ [key]: value });
  const controls = options[slug] && <InspectorControls><PanelBody title={title}>
      {Object.entries(options[slug]).map(([key, choices]) => <Choices key={key} label={optionLabels[key] || key[0].toUpperCase() + key.slice(1)} value={attributes[key]} choices={choices} onChange={set(key)} />)}
      {slug === 'layout' && attributes.variant === 'equal' && <ToggleControl label="Carousel navigation" help="Use Media blocks for slides. Shows two at a time, one on mobile." checked={attributes.carousel} onChange={set('carousel')} />}
      {slug === 'media' && <ToggleControl label="Expandable preview" help="Open tall artwork in a full-size viewer." checked={attributes.expandable} onChange={set('expandable')} />}
      {slug === 'media' && attributes.expandable && <TextControl label="Preview button text" placeholder="View full image" value={attributes.expandLabel} onChange={set('expandLabel')} />}
      {slug === 'layout' && !attributes.carousel && !['stack', 'logos'].includes(attributes.variant) && <ToggleControl label="Keep columns on narrow screens" checked={attributes.keepColumns} onChange={set('keepColumns')} />}
      {slug === 'media' && <ToggleControl label="Extend image past its content edges" checked={attributes.outset} onChange={set('outset')} />}
    </PanelBody></InspectorControls>;
  let content;
  if (slug in containers) {
    return <ContainerPreview slug={slug} attributes={attributes} props={props} controls={controls} />;
  } else if (slug === 'media') {
    content = <MediaPreview attributes={attributes} set={set} />;
  } else if (slug === 'palette-comparison') {
    content = <>
      <ServerSideRender block={namespace + slug} attributes={attributes} />
      <InspectorControls><PanelBody title="Palette content" initialOpen={false}>
        <Palette label="Original palette" presentation={attributes.presentation} imageId={attributes.originalImageId} onImageChange={set('originalImageId')} swatches={attributes.original} onChange={set('original')} />
        <Palette label="New palette" presentation={attributes.presentation} imageId={attributes.revisedImageId} onImageChange={set('revisedImageId')} swatches={attributes.revised} onChange={set('revised')} />
      </PanelBody></InspectorControls>
    </>;
  } else if (slug === 'case-studies-collection') {
    content = <>
      <Disabled><ServerSideRender block={namespace + slug} attributes={attributes} /></Disabled>
      <InspectorControls><PanelBody title="Case studies">
        <Collection items={attributes.items} onChange={set('items')} />
      </PanelBody></InspectorControls>
    </>;
  } else if (slug === 'form') {
    const formId = attributes.formId || config.formIds[attributes.formType];
    content = <>
      {formId && <Disabled><ServerSideRender block={namespace + slug} attributes={attributes} /></Disabled>}
      <InspectorControls><PanelBody title="Form settings">
      <Choices label="Form" value={attributes.formType} choices={[[ 'inquiry', 'Project inquiry' ], [ 'newsletter', 'Newsletter' ]]} onChange={set('formType')} />
      {formId ? <a href={`admin.php?page=forminator-cform-wizard&id=${formId}`}>Edit fields and settings in Forminator</a> : <p>Run the site content setup to create this form.</p>}
      </PanelBody></InspectorControls>
    </>;
  }
  return <div {...props}>
    {controls}
    {content}
  </div>;
}

Object.entries(config.blocks).forEach(([slug, [title, rawAttributes]]) => {
  const attributes = Array.isArray(rawAttributes) ? {} : rawAttributes;
  registerBlockType(namespace + slug, {
    apiVersion: 3,
    title,
    attributes,
    icon: slug === 'media' ? 'format-image' : 'layout',
    category: 'mae-storm-design',
    parent: slug === 'card' ? [namespace + 'cards'] : undefined,
    supports: { html: false },
    edit: (props) => <EditBlock {...props} slug={slug} title={title} />,
    save: () => slug in containers ? <InnerBlocks.Content /> : null,
  });
});

const heroLabels = {
  lead: 'Lead-in', headline: 'Headline', copy: 'Supporting copy', image: 'Hero image',
  link_one_text: 'First link label', link_one_url: 'First link URL', link_two_text: 'Second link label', link_two_url: 'Second link URL',
};

function HeroPanel({ postType }) {
  // The metabox host mounts separately from Gutenberg's React tree. Keep the
  // registered fields in core-data so REST saves, revisions and undo still work.
  const [host, setHost] = useState(null);
  useEffect(() => {
    const locate = () => {
      const node = document.getElementById('mae-hero-fields');
      if (node) {
        setHost(node);
        observer.disconnect();
      }
    };
    const observer = new MutationObserver(locate);
    observer.observe(document.body, { childList: true, subtree: true });
    locate();
    return () => observer.disconnect();
  }, []);
  const [meta = {}, setMeta] = useEntityProp('postType', postType, 'meta');
  const set = (key) => (value) => setMeta({ ...meta, [key]: value });
  return <>
    {host && createPortal(<div className="mae-fields">
      {config.hero.map((field) => {
        const key = `mae_hero_${field}`;
        const label = heroLabels[field];
        if (field === 'image') {
          return <ImagePicker key={key} label={label.toLowerCase()} id={meta[key]} onChange={set(key)} />;
        }
        const Control = field === 'copy' ? TextareaControl : TextControl;
        return <Control key={key} label={label} value={meta[key] || ''} onChange={set(key)}
          help={field === 'headline' ? 'Uses the post title when left blank.' : undefined} />;
      })}
    </div>, host)}
    {postType === 'mae_case_study' && <PluginDocumentSettingPanel name="mae-brand" title="Case study brand">
      <div className="mae-fields">
      {config.brand.map((field) => {
        const key = `mae_brand_${field}`;
        return <TextControl key={key} label={field === 'color' ? 'Brand color (hex)' : 'Gradient end (hex, optional)'} value={meta[key] || ''} onChange={set(key)} />;
      })}
      </div>
    </PluginDocumentSettingPanel>}
  </>;
}

function DocumentSettings() {
  const postType = useSelect((select) => select(editorStore).getCurrentPostType(), []);
  return ['page', 'mae_case_study'].includes(postType) ? <HeroPanel postType={postType} /> : null;
}

registerPlugin('mae-storm-design', { render: DocumentSettings });

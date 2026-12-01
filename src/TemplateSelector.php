<?php

namespace Mouseketeers\TemplateSelector;

use SilverStripe\Core\Extension;
use SilverStripe\Control\Director;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;
use SilverStripe\View\SSViewer;
use SilverStripe\View\ThemeResourceLoader;

class TemplateSelector extends Extension
{
    private static $db = [
        'Template' => 'Varchar(255)',
    ];

    /** Optional render identifier => label map, configured on the page class. */
    private static $template_selector_templates = [];

    public function updateCMSFields(FieldList $fields)
    {
        // SiteTree scaffolds every DB column into Root.Main; Layout is edited in Root.Settings instead.
        $fields->removeByName('Template');
    }

    public function updateSettingsFields(FieldList $fields)
    {
        // LeftAndMain replaces SSViewer's themes with the CMS themes. The editor
        // retains the public theme stack, including themes set at runtime.
        $themes = HTMLEditorConfig::getThemes() ?: SSViewer::get_themes();
        $source = $this->getTemplateOptions($themes);
        $saved = (string) $this->getOwner()->Template;
        if ($saved !== '' && !isset($source[$saved])) {
            $resolved = $this->getSelectedTemplate($themes);
            if ($resolved !== null) {
                // Keep existing basename-only values selected without a data migration.
                $source[$saved] = $source[$resolved];
                unset($source[$resolved]);
            } else {
                $source[$saved] = $saved . ' (unavailable)';
            }
        }
        if ($source) {
            $fields->addFieldToTab(
                'Root.Settings',
                DropdownField::create('Template', 'Layout', $source)->setEmptyString('Default'),
				'ParentTypeParentID'
            );
        }
    }

    /** Return theme-relative identifiers, exactly as passed to renderWith(). */
    public function getThemeFileList($themes = null)
    {
        return array_keys($this->getTemplateOptions($themes));
    }

    public function getTemplateOptions($themes = null)
    {
        $loader = ThemeResourceLoader::inst();
        $themes ??= SSViewer::get_themes();
        $configured = $this->getOwner()->config()->get('template_selector_templates');
        if ($configured) {
            $options = [];
            foreach ($configured as $identifier => $label) {
                if ($loader->findTemplate($identifier, $themes)) {
                    $options[$identifier] = $label;
                }
            }
            return $options;
        }

        $class = str_replace('\\', '/', ltrim($this->getOwner()->ClassName, '\\'));
        $shortName = ClassInfo::shortName($this->getOwner()->ClassName);
        $namespace = !str_contains($class, '/') ? '' : dirname($class) . '/';
        $directories = array_unique([$namespace . 'Layout/', 'Layout/']);
        $options = [];
        foreach ($directories as $directory) {
            foreach ($loader->getThemePaths($themes) as $themePath) {
                $path = Director::baseFolder() . '/' . $themePath . '/templates/' . $directory;
                foreach (glob($path . $shortName . '*.ss') ?: [] as $file) {
                    $name = basename($file, '.ss');
                    // The unsuffixed class template is the default, not a variant.
                    if ($name === $shortName || !is_file($file)) {
                        continue;
                    }
                    $identifier = $directory . $name;
                    $options[$identifier] = $this->getFreindlyTemplateNamesList([$identifier])[0];
                }
            }
        }
        return $options;
    }

    /** Resolve old basename values only against the available candidates. */
    public function getSelectedTemplate($themes = null)
    {
        $saved = (string) $this->getOwner()->Template;
        if ($saved === '') {
            return null;
        }
        $options = $this->getTemplateOptions($themes);
        if (isset($options[$saved])) {
            return $saved;
        }
        foreach ($options as $identifier => $label) {
            if ($saved === basename(str_replace('\\', '/', $identifier))) {
                return $identifier;
            }
        }
        return null;
    }

    // Retain the original public method name for backwards compatibility.
    public function getFreindlyTemplateNamesList($themeFileList = null)
    {
        $shortName = ClassInfo::shortName($this->getOwner()->ClassName);
        $labels = [];
        foreach ($themeFileList ?: [] as $item) {
            $name = basename(str_replace('\\', '/', $item));
            if (str_starts_with($name, $shortName)) {
                $name = substr($name, strlen($shortName));
            }
            $label = trim(preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', str_replace(['-', '_'], ' ', $name)));
            $labels[] = $label === '' ? $item : ucwords($label);
        }
        return $labels;
    }
}

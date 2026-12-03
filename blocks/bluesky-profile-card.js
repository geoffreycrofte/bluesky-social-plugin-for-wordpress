"use strict";

(function (blocks, element, components, i18n, blockEditor, serverSideRender) {
  const el = element.createElement;
  const { __ } = i18n;
  const { InspectorControls, useBlockProps } = blockEditor;
  const { PanelBody, ToggleControl, SelectControl } = components;
  const ServerSideRender = serverSideRender;

  const edit = function (props) {
    const { attributes, setAttributes } = props;
    const blockProps = useBlockProps();

    // Check if we should show account selector
    const showAccountSelector =
      window.blueskyBlockData &&
      window.blueskyBlockData.accounts &&
      window.blueskyBlockData.accounts.length > 1;

    return el(
      "div",
      blockProps,
      el(
        InspectorControls,
        { key: "inspector" },
        showAccountSelector
          ? el(
              PanelBody,
              {
                key: "account-options",
                title: __("Account", "social-integration-for-bluesky"),
              },
              el(SelectControl, {
                key: "account-select",
                label: __("Display Account", "social-integration-for-bluesky"),
                value: attributes.accountId,
                options: window.blueskyBlockData.accounts,
                onChange: function (value) {
                  setAttributes({ accountId: value });
                },
              }),
            )
          : null,
        el(
          PanelBody,
          {
            key: "formatting-options",
            title: __(
              "Profile Display Options",
              "social-integration-for-bluesky",
            ),
          },
          el(SelectControl, {
            key: "layout-select",
            label: __("Layout", "social-integration-for-bluesky"),
            value: attributes.layout,
            options: [
              {
                label: __(
                  "Default (global setting)",
                  "social-integration-for-bluesky",
                ),
                value: "",
              },
              {
                label: __("Normal", "social-integration-for-bluesky"),
                value: "default",
              },
              {
                label: __("Compact", "social-integration-for-bluesky"),
                value: "compact",
              },
            ],
            onChange: function (value) {
              setAttributes({ layout: value });
            },
          }),
          el(ToggleControl, {
            key: "banner-toggle",
            label: __("Display Banner", "social-integration-for-bluesky"),
            checked: attributes.displaybanner,
            onChange: function (value) {
              setAttributes({ displaybanner: value });
            },
          }),
          el(ToggleControl, {
            key: "avatar-toggle",
            label: __("Display Avatar", "social-integration-for-bluesky"),
            checked: attributes.displayavatar,
            onChange: function (value) {
              setAttributes({ displayavatar: value });
            },
          }),
          el(ToggleControl, {
            key: "counters-toggle",
            label: __("Display Counters", "social-integration-for-bluesky"),
            checked: attributes.displaycounters,
            onChange: function (value) {
              setAttributes({ displaycounters: value });
            },
          }),
          el(ToggleControl, {
            key: "bio-toggle",
            label: __("Display Bio", "social-integration-for-bluesky"),
            checked: attributes.displaybio,
            onChange: function (value) {
              setAttributes({ displaybio: value });
            },
          }),
          el(SelectControl, {
            key: "theme-select",
            label: __("Theme", "social-integration-for-bluesky"),
            value: attributes.theme,
            options: [
              {
                label: __(
                  "Plugin setting",
                  "social-integration-for-bluesky",
                ),
                value: "",
              },
              {
                label: __(
                  "System Preference",
                  "social-integration-for-bluesky",
                ),
                value: "system",
              },
              {
                label: __("Light", "social-integration-for-bluesky"),
                value: "light",
              },
              {
                label: __("Dark", "social-integration-for-bluesky"),
                value: "dark",
              },
            ],
            onChange: function (value) {
              setAttributes({ theme: value });
            },
          }),
        ),
      ),
      el(ServerSideRender, {
        key: "server-side-render",
        block: "bluesky-social/profile",
        attributes: attributes,
      }),
    );
  };

  blocks.registerBlockType("bluesky-social/profile", {
    apiVersion: 3,
    title: __("BlueSky Profile Card", "social-integration-for-bluesky"),
    icon: "admin-users",
    category: "widgets",
    keywords: [
      __("social", "social-integration-for-bluesky"),
      __("account", "social-integration-for-bluesky"),
      __("card", "social-integration-for-bluesky"),
    ],
    styles: [
      {
        name: "default",
        label: __("Rounded", "social-integration-for-bluesky"),
        isDefault: true,
      },
      {
        name: "outline",
        label: __("Outline", "social-integration-for-bluesky"),
      },
      {
        name: "squared",
        label: __("Squared", "social-integration-for-bluesky"),
      },
    ],
    attributes: {
      layout: {
        type: "string",
        default: "",
      },
      displaybanner: {
        type: "boolean",
        default: true,
      },
      displayavatar: {
        type: "boolean",
        default: true,
      },
      displaycounters: {
        type: "boolean",
        default: true,
      },
      displaybio: {
        type: "boolean",
        default: true,
      },
      theme: {
        type: "string",
        default: "", // Empty = follow the plugin setting.
      },
      accountId: {
        type: "string",
        default: "",
      },
    },
    supports: {
      anchor: true,
      align: true,
      ariaLabel: true,
      customClassName: true,
      html: false,
    },
    edit: edit,

    save: function () {
      return null;
    },
  });
})(
  window.wp.blocks,
  window.wp.element,
  window.wp.components,
  window.wp.i18n,
  window.wp.blockEditor,
  window.wp.serverSideRender,
);

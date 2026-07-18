(function (root) {
  "use strict";

  function own(object, key) {
    return Object.prototype.hasOwnProperty.call(object || {}, key);
  }

  function normalizeAttributes(value) {
    if (!value || typeof value !== "object" || Array.isArray(value)) return {};
    var result = {};
    Object.keys(value).forEach(function (name) {
      if (typeof value[name] === "string") result[name] = value[name];
    });
    return result;
  }

  function definitionCapabilities(definition) {
    var capabilities =
      definition && definition.capabilities
        ? definition.capabilities
        : {};
    return {
      content: capabilities.content === true,
      attributes: Array.isArray(capabilities.attributes)
        ? capabilities.attributes.slice()
        : [],
      multiple: Boolean(definition && definition.multiple),
    };
  }

  function diffNodeOverride(definition, initial, current) {
    initial = initial || {};
    current = current || {};
    var capabilities = definitionCapabilities(definition);
    var override = {};
    var styles = {};
    var allowed = Array.isArray(definition && definition.allowed_properties)
      ? definition.allowed_properties
      : [];

    allowed.forEach(function (property) {
      var before = own(initial.styles, property)
        ? String(initial.styles[property])
        : "";
      var after = own(current.styles, property)
        ? String(current.styles[property])
        : "";
      if (after !== before) styles[property] = after;
    });

    if (Object.keys(styles).length > 0) override.styles = styles;

    if (
      capabilities.content &&
      String(current.content || "") !== String(initial.content || "")
    ) {
      override.content = String(current.content || "");
    }

    var attributes = {};
    capabilities.attributes.forEach(function (name) {
      var before = own(initial.attributes, name)
        ? String(initial.attributes[name])
        : "";
      var after = own(current.attributes, name)
        ? String(current.attributes[name])
        : "";
      if (after !== before) attributes[name] = after;
    });
    if (Object.keys(attributes).length > 0) {
      override.attributes = attributes;
    }

    return override;
  }

  function isEmptyOverride(override) {
    return !override || Object.keys(override).length === 0;
  }

  root.ThemeBuilderBaseNodeUtils = Object.freeze({
    definitionCapabilities: definitionCapabilities,
    diffNodeOverride: diffNodeOverride,
    isEmptyOverride: isEmptyOverride,
    normalizeAttributes: normalizeAttributes,
  });
})(window);

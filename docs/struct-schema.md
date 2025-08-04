# definition(s) for valid struct for `\handcode\dynamicFormModel\DynamicFormModel`

- ### formName:
  - scope: root level
  - desc: formName of the model used in activeForms to namespace the attributes of the dynamic model
- ### fieldset: 
  - desc: name of the form input group
  - type: null|string
  - scope: 
    - at root the default for al attributes without specific fieldset config
    - as attribute property the group for the spcific attribute
- ### attributes
  - scope: root level
  - type: null|string[]|array
    - if null
      - attributes for the model can be provided via constructor
      - see: `\handcode\dynamicFormModel\DynamicFormModel::$useConstructorAttributes`
    - if string[]
      - string array items are treated as attribute names
      - rules and input definitions are used from defaults
    - if array, key => value pairs can be:
      - **value**:
        - typ: mixed
        - current/default value, values can also provided via contructor init 
        - see: `\handcode\dynamicFormModel\DynamicFormModel::$useConstructorAttributes`
      - **input**: `@input-ref`
      - **rules**: `@rules-ref`
      - **fieldset**: `@fieldset-ref`
      - **hint**:
        - type: null|string
        - the attributeHint
      - **label**:
        - type: null|string
        - the attributeLabel
- ### input:
  - **scope**: 
    - if used as root property, it defines the default input used for all attributes without specific input config
    - if used as attribute property it definies the input for the specific attribute
  - **type**: null|string|array
    - if string:
      - value is used as input type, see yii ActiveField Types
    - if array key value pairs can be:
      - `string`: if no callback, type or widget is defined, the first array item is used as tyype, like yii do with className config in various places
      - **options**: array of options for the activeInputField, if not set all array items without "special usage" are used
      - **inputCallback**:
        - will be called with inputCallback(ActiveForm $form, Model $model, string $attribute, array $options) and should return the
          ActiveForm Input.
        - if defined, type, widget, etc. will be ignored and "the rest of the input config will be used as callback $options param
        - can be used at top level of the struct to define default input type
        - or as key in the subarray within on attribute definition
      - **widget**:
        - can be used inside a `input` config array to define a widgetClass name that should be used as inputWidget
        - if set, `KEY_INPUT_TYPE` will be ignored
      - **itemsCallback**:
        - can be used inside a self::KEY_INPUT config array to define a callback which will be called
          to get the items array that should be used as items param when initializing a list input
          like dropDownList, checkBoxList,...
        - as the items array will be used as items param before options, it should only be declared IF a
          list input defined as type!
      - **items**:
        - can be used inside a self::KEY_INPUT config array to define the items array that
          should be used as items param when initializing a list input like dropDownList, checkBoxList,...
        - The array is used "as is" so you have to define proper key => value pairs
        - as the items array will be used as items param before options, it should only be declared IF a
          list input defined as type!
      - **itemValues**:
        - nearly the same as items
        - difference: the given values are mapped as key => value pairs, so you can define simple arrays as items
- ### rules:
  - array of valid validation rules WITHOUT the first param (the attribute name)
  - The attribute name will be appended dynamically in the rule while initializing the attributes from struct



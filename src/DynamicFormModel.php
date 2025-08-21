<?php
/**
 * @author: Jens Giessmann <jg@handcode.de>
 * @copyright: 2025, Jens Giessmann
 */

namespace handcode\dynamicFormModel;

use JsonSerializable;
use yii\base\DynamicModel;
use yii\helpers\Html;
use yii\helpers\Inflector;
use yii\helpers\Json;
use yii\widgets\ActiveForm;

/**
 * DynamicFormModel implements an enhanced dynamicModel
 * - that is configurable with a given config struct
 * - that accepts attributes as json string as first param for _construct()
 * - implements the JsonSerializable interface and therefor can be easily "used" as json
 * - have a "funny" config struct that can be used to build very simple,
 *   but also very complex and flexible dynamicModels, with properties liek hints, labels,...
 *   but also validation rules, inputFiled config and some more.
 *
 * for more infos and examples, see ../README.md
 *
 * @property null|string|array $struct
 * @property-read array $defaultRules
 * @property-read array|mixed|string[] $defaultInput
 */

class DynamicFormModel extends DynamicModel implements JsonSerializable, DynamicFormModelInterface
{
    /**
     * key for the formName of the model
     * - can be used at top level of the struct
     */
    const KEY_NAME = "formName";

    /**
     * key of the struct array where the properties are defined
     * - can be used at top level of the struct
     */
    const KEY_PROPERTIES = "properties";
    /**
     * key of the rules defined in the struct.
     * - can be used at top level of the struct to define default rules
     * - or as key in the subarray within one property definition.
     */
    const KEY_RULES = "rules";
    /**
     * key for the (init) value within one property definition
     */
    const KEY_VALUE = "value";
    /**
     * key for the attributeLabel within one property definition
     * - will be used in activeFormFields
     */
    const KEY_LABEL = 'label';
    /**
     * key for the attributeHint within one property definition
     * - will be used in activeFormFields
     */
    const KEY_HINT = 'hint';
    /**
     * field input type definition for the generated form
     * - can be used at top level of the struct to define default input type
     * - or as key in the subarray within on property definition
     */
    const KEY_INPUT = 'input';
    /**
     * inputCallback definition for the generated form input
     * will be called with inputCallback(ActiveForm $form, Model $model, string $attribute, array $options) and should return the
     * ActiveForm Input.
     * - if defined, type, widget, etc. will be ignored and "the rest of the input config will be
     *   used as callback $options param
     * - can be used at top level of the struct to define default input type
     * - or as key in the subarray within on property definition
     */
    const KEY_INPUT_CALLBACK = 'inputCallback';
    /**
     * can be used inside a self::KEY_INPUT config array to define a widgetClass name that
     * should be used as inputWidget
     * - if set, self::KEY_INPUT_TYPE will be ignored
     */
    const KEY_INPUT_WIDGET = 'widget';
    /**
     * can be used inside a self::KEY_INPUT config array to define type for the ActiveField that
     * should be used
     * - if self::KEY_INPUT_WIDGET is defined, it will be ignored
     */
    const KEY_INPUT_TYPE = 'type';
    /**
     * can be used inside a self::KEY_INPUT config array to define an options array that
     * should be used when initializing the input as widget or ActiveField
     */
    const KEY_INPUT_OPTIONS = 'options';
    /**
     * can be used inside a self::KEY_INPUT config array to define the items array that
     * should be used as items param when initializing a list input like dropDownList, checkBoxList,...
     * The array is used "as is" so you have to define proper key => value pairs
     *
     * as the items array will be used as items param before options, it should only be declared IF a
     * list input defined as type!
     */
    const KEY_INPUT_LIST_ITEMS = 'items';
    /**
     * same as KEY_INPUT_LIST_ITEMS
     * difference:
     * the given values are mapped as key => value pairs, so you can define simple arrays as items
     */
    const KEY_INPUT_LIST_ITEM_VALUES = 'itemValues';
    /**
     * can be used
     * - at top level of the struct to define default fieldSet
     * - within property definition to group properties in different fieldSets
     * value will be the legend/name of the fieldset
     * each name will define a new fieldset when first found
     * 
     * if min. one fieldset is defined, all properties without defined fieldset are ordered in a 'default' set.
     */
    const KEY_FIELD_SET = 'fieldset';
    /**
     * can be used inside a self::KEY_INPUT config array to define a callback which will be called
     * to get the items array that should be used as items param when initializing a list input
     * like dropDownList, checkBoxList,...
     * as the items array will be used as items param before options, it should only be declared IF a
     * list input defined as type!
     */
    const KEY_INPUT_LIST_ITEMS_CALLBACK = 'itemsCallback';

    /**
     * if true, and struct->properties is empty, the properties which are set via model constructor are used
     *
     * @var bool
     */
    public $useConstructorAttributes = false;

    /**
     * set optional default fieldset name for all properties that have no fieldset defined
     */
    public $defaultFieldSet;

    /**
     * class that is used in self::validateStruct() as validation model
     *
     * @var string
     */
    public $structValidationModelClass = DynamicFormModelStruct::class;

    /**
     * id is a counter to store the number of instances of this class
     * if no fromName is given via config struct,
     * this counter will be appended to the parent::formName()
     * to be able to init multiple instances in one form/request
     * like id counter in widgets
     *
     * @var int
     */
    static protected $id = 0;

    /**
     * false indicate that the struct is not set via self::setStruct() yet
     *
     * @var array|string|null|false
     */
    protected $_struct;

    /**
     * internal vars which are set while initialising the model from
     * given struct
     *
     * @var array
     */
    protected $_structPropertyNames = [];
    protected $_defaultRules = [];
    protected $_formName;
    protected $_attributeHints = [];
    protected $_propertyInputs = [];
    protected $_defaultInput = [];
    protected $_fieldSets = [];
    protected $_hiddenFieldSet = '_';
    protected $_structErrors;

    /**
     * overload the constructor of the base class so attributes can be provided as
     * json string in addition to array as in parent
     *
     * @inheritDoc
     * @param array|string $attributes
     * @param $config
     */
    public function __construct(array|string $attributes = [], $config = [])
    {
        if (static::jsonValidate($attributes) ) {
            $attributes = \yii\helpers\Json::decode($attributes) ?: [];
        }
        parent::__construct($attributes, $config);
    }

    /**
     * just increment static counter used for dynamic formName default
     *
     * @inheritDoc
     * @return void
     */
    public function init()
    {
        parent::init();
        self::$id++;

    }

    /**
     * if DynamicFormModel::KEY_NAME is defined in the struct this given value is returned,
     * otherwise the value from parent::formName()
     *
     * @return string
     * @throws \yii\base\InvalidConfigException
     */
    public function formName()
    {
        if (!empty($this->_formName)) {
            return $this->_formName;
        }
        $this->_formName = parent::formName() . self::$id;
        return $this->_formName;
    }

    /**
     * we need a way to explicitly set the formName to control it independently of the struct
     * (e.g. if one create multiple models from the same struct)
     *
     * @param $name
     *
     * @return void
     */
    public function setFormName($name)
    {
        $this->_formName = $name;
    }

    /**
     * @param array|string $struct
     *
     * @return bool
     */
    public function setStruct(array|string $struct)
    {
        try {
           $this->_struct = $this->structToArray($struct);
        } catch(\Exception) {
             \Yii::error('invalid json provided as struct', __METHOD__);
            return false;
        }
        return $this->initFromStruct();
    }

    /**
     * return the defined struct for this model
     *
     * @return array|string|null
     */
    public function getStruct()
    {
        return $this->_struct;
    }

    /**
     * ensure we get an array from given struct
     * - struct can be a php array -> nothing is done
     * - a json string that can be decoded to the struct array
     *
     * @param array|string $struct
     * @return array|null struct array or null if string is not valid json
     */
    public function structToArray(array|string $struct)
    {
        if (is_array($struct)) {
            return $struct;
        }
        if (is_string($struct)) {
            try {
                $encodedStruct = Json::decode($struct);
                if ($encodedStruct) {
                    return $encodedStruct;
                }
            } catch(\Exception) {
                \Yii::error('invalid json provided as struct', __METHOD__);
                return null;
            }
        }
        return null;
    }

    /**
     * init the model according to the given struct
     *
     * @return false|void
     */
    protected function initFromStruct()
    {
        if (!is_array($this->struct)) {
            return false;
        }
        if (isset($this->struct[self::KEY_NAME])) {
            $this->_formName = $this->struct[self::KEY_NAME];
        }
        if (isset($this->struct[self::KEY_RULES])) {
            $this->initDefaultRules($this->struct[self::KEY_RULES]);
        }
        if (isset($this->struct[self::KEY_INPUT])) {
            $this->initDefaultInput($this->struct[self::KEY_INPUT]);
        }
        if (!empty($this->struct[self::KEY_FIELD_SET]) && is_string($this->struct[self::KEY_FIELD_SET])) {
            $this->defaultFieldSet = $this->struct[self::KEY_FIELD_SET];
        }
        if (isset($this->struct[self::KEY_PROPERTIES])) {
            $this->initProperties($this->struct[self::KEY_PROPERTIES]);
        } else {
            // should constructor attributes used as fallback?
            if ($this->useConstructorAttributes && !empty($this->getAttributes())) {
                $this->initProperties(array_keys($this->getAttributes()));
            }
        }
    }

    /**
     * init the dynamicModel properties and validation rules
     *
     * @uses self::ensureProperty()
     */
    protected function initProperties(array $properties)
    {
        foreach ($properties as $name => $options) {
            // if we only get a property name, init as options struct with defaults as we
            // do not want to write redundant init code.
            // in php the key name will be an int, but as in json the key can be also a string, we only check $options here.
            if (is_string($options)) {
                $name = $options;
                $options = [];
            }
            // if we have property name with options
            // we check and init the various possible options now
            if (is_string($name) && is_array($options)) {
                if (isset($options[self::KEY_VALUE])) {
                    $this->ensureProperty($name, $options[self::KEY_VALUE]);
                } else {
                    $this->ensureProperty($name);
                }
                if (isset($options[self::KEY_RULES])) {
                    $this->ensurePropertyRules($name, $options[self::KEY_RULES]);
                } else {
                    $this->ensurePropertyRules($name);
                }
                if (isset($options[self::KEY_INPUT])) {
                    $this->ensurePropertyInput($name, $options[self::KEY_INPUT]);
                } else {
                    $this->ensurePropertyInput($name);
                }
                if (isset($options[self::KEY_FIELD_SET])) {
                    $this->addToFieldSet($name, $options[self::KEY_FIELD_SET]);
                }
                if (isset($options[self::KEY_LABEL])) {
                    $this->setAttributeLabel($name, $options[self::KEY_LABEL]);
                }
                if (isset($options[self::KEY_HINT])) {
                    $this->setAttributeHint($name, $options[self::KEY_HINT]);
                }
            }
        }
    }

    protected function addToFieldSet(string $name, string $set)
    {
        if (!array_key_exists($set, $this->_fieldSets)) {
            $this->_fieldSets[$set] = [];
        }
        $this->_fieldSets[$set][] = $name;
    }

    /**
     * get the (optional) fieldset for given property name
     *
     * set will be one of:
     * - set defined whithin property struct
     * - defaultFieldSet of this model
     * - _hiddenFieldSet defined in this model
     *
     * @param string $name
     *
     * @return string
     */
    protected function getFieldSet(string $name)
    {
        if (!empty($this->_fieldSets)) {
            foreach ($this->_fieldSets as $set => $properties) {
                if (in_array($name, $properties)) {
                    return $set;
                }
            }
        }
        return $this->defaultFieldSet ?: $this->_hiddenFieldSet;
    }

    protected function initDefaultInput(array|string $input)
    {
        if (is_array($input)) {
            $this->_defaultInput = $input;
        }
        if (is_string($input)) {
            $this->_defaultInput = [$input];
        }
    }

    /**
     * set the default Rules for this model that are used for all properties which have no own rule
     * defined in self::struct
     *
     * - The given rules must be an array of rules or a string which can be decoded as Json
     * - The resulting array should be an array of valid validation rules WITHOUT the first param (the property name)
     * - The property name will be appended dynamically in the rule while initializing the properties from struct
     *
     * @param array|string $rules
     *
     * @return void
     */
    protected function initDefaultRules(array|string $rules)
    {
        if (is_array($rules)) {
            $this->_defaultRules = $rules;
        }
        if (is_string($rules)) {
            $this->_defaultRules = [$rules];
        }
    }

    /**
     * get the defaultInput config for each property that has no input defined in struct
     *
     * @return array
     */
    public function getDefaultInput()
    {
        $fallback = [
            'type' => 'text',
        ];
        return $this->_defaultInput ?: $fallback;
    }

    /**
     * get the defaultRule for each property that has no rule defined in struct
     *
     * @return array
     */
    public function getDefaultRules()
    {
        $fallback = [
            'trim',
            ['string', 'skipOnEmpty' => true]
        ];
        return $this->_defaultRules ?: $fallback;
    }

    /**
     * init the rules for given property from the rules values of the property struct itself,
     * or as fallback from getDefaultRules()
     *
     * TODO: check and fix so that multiple calls results in "clean" rule set (no duplicates)
     *
     * @param string $name
     * @param string|array|null $rules
     *
     * @return void
     */
    protected function ensurePropertyRules(string $name, mixed $rules = null)
    {

        $rules = $rules ?: $this->getDefaultRules();
        // simply use rule as validator name, e.g. 'trim'
        if (is_string($rules)) {
            $this->addRule($name, $rules);
        }
        // if we get an array of rules, process them
        if (is_array($rules)) {
            foreach ($rules as $rule) {
                // if this rule is just as string, use it as validator name
                if (is_string($rule)) {
                    $this->addRule($name, $rule);
                }
                // if rule is an array, get the first element as validator name and use "the rest"
                // as validator options
                if (is_array($rule)) {
                    // get the first element from rule array as validator name
                    // the rest of rule array will be used as validator options
                    $validator = array_shift($rule);
                    if (!empty($validator)) {
                        $this->addRule($name, $validator, $rule ?: []);
                    }
                }
            }
        }
        #Yii::debug($this->getValidators());
    }

    /**
     * init the input config for given property from the input values of the property struct itself,
     * * or as fallback from getDefaultInput()
     *
     * @param string $name
     * @param string|array|null $input
     *
     * @return void
     */
    protected function ensurePropertyInput(string $name, mixed $input = null)
    {

        $inputConfig = [
            self::KEY_INPUT_CALLBACK => null,
            self::KEY_INPUT_WIDGET => null,
            self::KEY_INPUT_TYPE => null,
            self::KEY_INPUT_OPTIONS => [],
            self::KEY_INPUT_LIST_ITEMS => null,
            self::KEY_INPUT_LIST_ITEMS_CALLBACK => null,
        ];
        $input = $input ?: $this->getDefaultInput();
        // if we get only one string as input config, just use it as input type.
        if (is_string($input)) {
            $inputConfig[self::KEY_INPUT_TYPE] = $input;
            $this->_propertyInputs[$name] = $inputConfig;
            return;
        }
        // if we got an array as input config we must check what should be done...
        if (is_array($input)) {
            // first, check if got subConfigs with known keys, if yes, assign them to the $inputConfig and
            // remove them from given config.


            // -> options as array?
            if (array_key_exists(self::KEY_INPUT_OPTIONS, $input)
                && is_array($input[self::KEY_INPUT_OPTIONS])) {

                $this->assignToAndUnsetFrom(self::KEY_INPUT_OPTIONS, $input, $inputConfig);

            }
            // -> callback for the input?
            if (array_key_exists(self::KEY_INPUT_CALLBACK, $input)
                && !empty($input[self::KEY_INPUT_CALLBACK])
                && is_callable($input[self::KEY_INPUT_CALLBACK])
            ) {
                $this->assignToAndUnsetFrom(self::KEY_INPUT_CALLBACK, $input, $inputConfig);

            }
            // -> widget class name as string?
            if (array_key_exists(self::KEY_INPUT_WIDGET, $input)
                && is_string($input[self::KEY_INPUT_WIDGET])) {

                $this->assignToAndUnsetFrom(self::KEY_INPUT_WIDGET, $input, $inputConfig);
            }
            // -> no widget but type as string?
            if (empty($inputConfig[self::KEY_INPUT_WIDGET])
                && array_key_exists(self::KEY_INPUT_TYPE, $input)
                && is_string($input[self::KEY_INPUT_TYPE])) {

                $this->assignToAndUnsetFrom(self::KEY_INPUT_TYPE, $input, $inputConfig);

            }
            // -> list itemsCallback as callable? if yes, assign and init items from callable
            if (array_key_exists(self::KEY_INPUT_LIST_ITEMS_CALLBACK, $input)
                && !empty($input[self::KEY_INPUT_LIST_ITEMS_CALLBACK])
                && is_callable($input[self::KEY_INPUT_LIST_ITEMS_CALLBACK])) {

                $this->assignToAndUnsetFrom(self::KEY_INPUT_LIST_ITEMS_CALLBACK, $input, $inputConfig);
                $inputConfig[self::KEY_INPUT_LIST_ITEMS] = call_user_func($inputConfig[self::KEY_INPUT_LIST_ITEMS_CALLBACK]);

            }
            // -> no list item callback but list items as an array?
            if (empty($inputConfig[self::KEY_INPUT_LIST_ITEMS_CALLBACK])
                && array_key_exists(self::KEY_INPUT_LIST_ITEMS, $input)
                && is_array($input[self::KEY_INPUT_LIST_ITEMS])) {

                $this->assignToAndUnsetFrom(self::KEY_INPUT_LIST_ITEMS, $input, $inputConfig);

            }
            // still no items but itemValues as an array that should be mapped as key->values?
            if (empty($inputConfig[self::KEY_INPUT_LIST_ITEMS])
                && array_key_exists(self::KEY_INPUT_LIST_ITEM_VALUES, $input)
                && is_array($input[self::KEY_INPUT_LIST_ITEM_VALUES])) {
                $inputConfig[self::KEY_INPUT_LIST_ITEMS] = array_combine($input[self::KEY_INPUT_LIST_ITEM_VALUES],$input[self::KEY_INPUT_LIST_ITEM_VALUES]);
                $this->assignToAndUnsetFrom(self::KEY_INPUT_LIST_ITEM_VALUES, $input, $inputConfig);
            }
            // -> if still no callback, type or widget defined for this input, but we still have an "array"
            // we use "the first array item as type", like yii do with className config in various places.
            if (empty($inputConfig[self::KEY_INPUT_CALLBACK])
                && empty($inputConfig[self::KEY_INPUT_WIDGET])
                && empty($inputConfig[self::KEY_INPUT_TYPE])
                && is_array($input)) {

                    $inputConfig[self::KEY_INPUT_TYPE] = array_shift($input);
            }
            // -> if still no options for the input are defined, but we still have an "array"
            // we use this array as options.
            if (empty($inputConfig[self::KEY_INPUT_OPTIONS]) && is_array($input)) {
                $inputConfig[self::KEY_INPUT_OPTIONS] = $input;
            }

        }
        // Yii::debug($inputConfig);
        $this->_propertyInputs[$name] = $inputConfig;
    }

    /**
     * @param string $key
     * @param array $from
     * @param array $to
     *
     * @return void
     */
    private function assignToAndUnsetFrom(string $key, array &$from, array &$to)
    {
        $to[$key] = $from[$key];
        unset($from[$key]);
    }

    /**
     * ensure that the given $name exists as properties within this dynamicModel
     * - if the property already exist, nothing is done
     * - else, the property will be defined with given value
     * - in all cases self::ensureStructProperty is called
     *
     * @param string $name
     * @param null $value
     *
     * @return void
     */
    protected function ensureProperty(string $name, $value = null)
    {
        if (!$this->hasAttribute($name)) {
            $this->defineAttribute($name, $value);
        }
        $this->ensureStructProperty($name);
    }

    /**
     * ensure the given property name is defined in _structPropertyNames which
     * defines which values will be used in self::_toString and self::toJson()
     *
     * @param string $name
     *
     * @return void
     */
    protected function ensureStructProperty(string $name) {
        if (!in_array($name, $this->_structPropertyNames)) {
            $this->_structPropertyNames[] = $name;
        }
    }


    /**
     * return hints array merged from parent::attributeHints() and hint
     * defined in dynamicModel struct
     * Hint values can/will be set with self::setAttributeHint()
     *
     * @return array
     */
    public function attributeHints()
    {
        return array_merge(parent::attributeHints(), $this->_attributeHints);
    }

    /**
     * set hint for given attribute name
     *
     * @param string $name
     * @param string $hint
     *
     * @return void
     */
    public function setAttributeHint(string $name, string $hint)
    {
        $this->_attributeHints[$name] = $hint;
    }

    /**
     * return the ActiveForm fields for the properties defined
     * in the struct of this model
     *
     * @param ActiveForm $form
     *
     * @return string
     * @throws \Exception
     */
    public function formFields(ActiveForm $form)
    {
        $inputs = [];
        // init fallback: use all attributes of the dynamicModel
        $properties = $this->getAttributes();
        // if properties are set via self::setStruct() only the defined properties are used
        if (!empty($this->_structPropertyNames) && !empty($this->getAttributes())) {
            $properties = $this->getAttributes($this->_structPropertyNames);
        }
        // init default fieldset
        $fieldsets = [];
        foreach ($properties as $property => $value) {
            if (is_string($property)) {
                $set = $this->getFieldSet($property) ?: $this->_hiddenFieldSet;
                $fieldsets[$set][] = $this->getActiveFieldForProperty($form, $property);
                #$inputs[] = $this->getActiveFieldForProperty($form, $property);
            }
        }
        $out = [];
        foreach ($fieldsets as $set => $inputs) {
            // properties in hidden fieldset require no fieldSet Tag
            if (!is_string($set) || $set === $this->_hiddenFieldSet) {
                $out[] = implode(PHP_EOL, $inputs);
            } else {
                $out[] = Html::beginTag('fieldset');
                $out[] = Html::tag('legend', Html::encode(Inflector::titleize($set)));
                $out[] = implode(PHP_EOL, $inputs);
                $out[] = Html::endTag('fieldset');
            }
        }
        return implode(PHP_EOL, $out);
    }

    /**
     * @param ActiveForm $form
     * @param string $property
     *
     * @return \yii\widgets\ActiveField
     * @throws \Exception
     */
    protected function getActiveFieldForProperty(ActiveForm $form, string $property)
    {

        // get the ActiveField instance for this property in this form
        $activeField = $form->field($this, $property);

        // do we have input config for this property?
        if (!empty($this->_propertyInputs[$property])) {
            $inputConfig = $this->_propertyInputs[$property];

            // callback which provide the whole form input?
            if (!empty($inputConfig[self::KEY_INPUT_CALLBACK])) {
                return call_user_func(
                    $inputConfig[self::KEY_INPUT_CALLBACK],
                    $form,
                    $this,
                    $property,
                    $inputConfig[self::KEY_INPUT_OPTIONS]
                );
            }

            // should an inputWidget initialized?
            if (!empty($inputConfig[self::KEY_INPUT_WIDGET])) {
                return $activeField->widget(
                    $inputConfig[self::KEY_INPUT_WIDGET],
                    $inputConfig[self::KEY_INPUT_OPTIONS]
                );
            }

            // check if we have a valid ActiveField methodName as type, if yes we will call this method
            if (is_string($inputConfig[self::KEY_INPUT_TYPE]) && $activeField->hasMethod(
                    $inputConfig[self::KEY_INPUT_TYPE]
                )) {
                $inputMethodName = $inputConfig[self::KEY_INPUT_TYPE];
                // if we get items, it "seems" that we should set items as first param as for dropDownList(), checkboxList(),....
                if (!empty($inputConfig[self::KEY_INPUT_LIST_ITEMS])) {
                    return $activeField->{$inputMethodName}(
                        $inputConfig[self::KEY_INPUT_LIST_ITEMS],
                        $inputConfig[self::KEY_INPUT_OPTIONS]
                    );
                } else {
                    // without items, just call the method with given options
                    return $activeField->{$inputMethodName}($inputConfig[self::KEY_INPUT_OPTIONS]);
                }
            }
            // otherwise, initialize a "normal" ActiveField input with the given type as option.
            return $activeField->input(
                $inputConfig[self::KEY_INPUT_TYPE],
                $inputConfig[self::KEY_INPUT_OPTIONS]
            );
        }

        // still here? then this is the very last fallback for undefined property inputs...
        return $activeField->input('text');
    }

    /**
     * get object properties as json from Serializer
     *
     * @return string
     * @throws \JsonException
     */
    public function toJson()
    {
        return json_encode($this, JSON_THROW_ON_ERROR);
    }

    /**
     * @throws \JsonException
     */
    public function __toString()
    {
        return $this->toJson() ?: '';
    }

    /**
     *
     * get the properties defined in struct as array for jsonSerializer like e.g. json_encode
     *
     * implementation of the JsonSerializable interface
     * @inheritDoc
     */
    public function jsonSerialize(): mixed
    {
        $properties = [];
        if (!empty($this->_structPropertyNames) && !empty($this->getAttributes())) {
            $properties = $this->getAttributes($this->_structPropertyNames);
        }
        ksort($properties);
        return $properties ?: [];
    }

    /**
     * @param $json
     * @param $depth
     * @param $flags
     *
     * @return bool
     */
    protected static function jsonValidate($json, $depth = 512, $flags = 0) {

        if (!is_string($json)) {
            return false;
        }
        // only available since php >= 8.3
        if (function_exists('json_validate')) {
            return json_validate($json);
        }
        // ... else fallback for php < 8.3
        try {
            json_decode($json, false, $depth, $flags | JSON_THROW_ON_ERROR);
            return true;
        } catch (\JsonException $e) {
            return false;
        }
    }

    /**
     * @param array|string|null $struct
     * @return bool
     */
    public function validateStruct(array|string $struct = null)
    {
        $struct = $struct ?: $this->getStruct();
        $validationModel = new DynamicFormModelStruct($struct);
        if (! $validationModel->validate()) {
            $this->_structErrors = $validationModel>$this->getErrors();
        }
        return empty($this->_structErrors);
    }

    /**
     * @return array|null
     */
    public function getStructErrors()
    {
        return $this->_structErrors;
    }
}
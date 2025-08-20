<?php
/**
 * @author: Jens Giessmann <jg@handcode.de>
 * @copyright: 2025, Jens Giessmann
 */

namespace handcode\dynamicFormModel;

use yii\base\DynamicModel;
use yii\helpers\Inflector;
use yii\helpers\Json;

/**
 * this model can be used to validate a struct defined for a DynamicFromModel
 * The struct must be provided as first constructor param as jsonString or array
 */
class DynamicFormModelStruct extends DynamicModel
{

    /**
     * set to false if struct must json serializable as we can not "convert" closures in jsonString
     *
     * @var bool
     */
    public $allowClosures = true;

    public function __construct(array|string $attributes = [], $config = [])
    {
        if (is_string($attributes)) {
            try {
                $encodedAttributes = Json::decode($attributes);
                if ($encodedAttributes) {
                    $attributes =$encodedAttributes;
                }
            } catch(\Exception) {
                \Yii::error('invalid json provided as struct', __METHOD__);
            }
        }
        parent::__construct($attributes, $config);
    }

    public function rules()
    {
        $rules = parent::rules();
        // as we are ian dynamic model context we must check if the (optional) attributes are set to prevent undefined errors
        if ($this->hasAttribute(DynamicFormModel::KEY_PROPERTIES)) {
            $rules[] = [[DynamicFormModel::KEY_PROPERTIES], 'validateStructProperties'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_INPUT)) {
            $rules[] = [[DynamicFormModel::KEY_INPUT], 'validateStructInput'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_RULES)) {
            $rules[] = [[DynamicFormModel::KEY_RULES], 'validateStructRules'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_NAME)) {
            $rules[] = [[DynamicFormModel::KEY_NAME], 'string'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_FIELD_SET)) {
            $rules[] = [[DynamicFormModel::KEY_FIELD_SET], 'validateStructFieldset'];
        }
        return $rules;
    }

    /**
     * validate root 'properties'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return true|void
     */
    public function validateStructProperties($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $attributeValue = $this->$attribute;
        // if empty just return as anything here is optional
        if (empty($attributeValue)) {
            return true;
        }
        // if only one string, this is a property name and must be a valid php var name
        if (is_string($attributeValue)) {
            if ($this->validateVarname($attributeValue, $attribute)) {
                return true;
            }
        }

        if (is_array($attributeValue)) {
            foreach ($attributeValue as $key => $value) {
                // if value is string, this is used as property name and must be a valid php var name
                if (is_string($value) && $this->validateVarname($value, [$attribute, (string)$value])) {
                    continue;
                }
                // else: check the struct of the array and it's childs
                if (is_array($value)) {
                    // if we got an array, the key is the property name and must be a valid php var name
                    $this->validateVarname($key, [$attribute, (string)$key]);
                    foreach ($value as $childKey => $childValue) {
                        // validate input child values
                        if ($childKey === DynamicFormModel::KEY_INPUT) {
                            $this->validateInputValue($childValue,  [$attribute, $key, $childKey]);
                            continue;
                        }
                        // validate rules child values
                        if ($childKey === DynamicFormModel::KEY_RULES) {
                            $this->validateRulesValue($childValue,  [$attribute, $key, $childKey]);
                            continue;
                        }
                        // validate fieldset child value
                        if ($childKey === DynamicFormModel::KEY_FIELD_SET) {
                            $this->validateFieldsetValue($childValue, [$attribute, $key, $childKey]);
                            continue;
                        }
                        // validate hint child value
                        if ($childKey === DynamicFormModel::KEY_HINT) {
                            $this->validatePropertyHintValue($childValue, [$attribute, $key, $childKey]);
                            continue;
                        }
                        // validate label child value
                        if ($childKey === DynamicFormModel::KEY_LABEL) {
                            $this->validatePropertyLabelValue($childValue, [$attribute, $key, $childKey]);
                            continue;
                        }
                        // validate property default value
                        if ($childKey === DynamicFormModel::KEY_VALUE) {
                            $this->validatePropertyDefaultValue($childValue, [$attribute, $key, $childKey]);
                            continue;
                        }

                        $this->addError([$attribute, (string)$key], 'unknown option: ' . (string)$childKey);

                    }

                }
            }
            return;
        }

        $this->addError($attribute, 'type of ' . $attribute . ' must be: null, string or array');
    }

    /**
     *  validate root 'input'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructInput($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateInputValue($this->$attribute, $attribute);

    }

    /**
     * validate root 'rules'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructRules($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateRulesValue($this->$attribute, $attribute);
    }

    /**
     * validate root 'fieldset'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructFieldset($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateFieldsetValue($this->$attribute, $attribute);
    }

    /**
     * validate root 'formName'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructFormname($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        if (! $this->emptyOrString($this->$attribute)) {
            $this->addError($attribute, 'type of formName must be: null or string');
        }
    }

    /**
     * validate value for one 'input' key
     *
     * @param $value
     * @param string|array $structPath
     * @return void
     */
    protected function validateInputValue($value, $structPath)
    {
        if ($this->emptyOrString($value)) {
            return;
        }
        if (is_array($value)) {
            foreach ($value as $optKey => $optValue) {
                $optPath = self::pathAdd($optKey, $structPath);
                // check callback options
                if ($optKey === DynamicFormModel::KEY_INPUT_CALLBACK
                    || $optKey === DynamicFormModel::KEY_INPUT_LIST_ITEMS_CALLBACK
                ) {
                    $this->validateCallbackValue($optValue, $optPath);
                    continue;
                }
                // check options that must be arrays
                if ($optKey === DynamicFormModel::KEY_INPUT_LIST_ITEM_VALUES
                    || $optKey === DynamicFormModel::KEY_INPUT_LIST_ITEMS
                    || $optKey === DynamicFormModel::KEY_INPUT_OPTIONS
                ) {
                    if (!is_array($optValue)) {
                        $this->addError($optPath, 'type of input.' . $optKey . ' must be an array');
                    }
                    continue;
                }
                // check string options
                if ($optKey === DynamicFormModel::KEY_INPUT_WIDGET) {
                    if (!$this->emptyOrString($optValue)) {
                        $this->addError($optPath, 'type of input.' . $optKey . ' must be: null or string');
                    }
                }
            }
            return;
        }

        $this->addError($structPath, 'type of input must be: null, string or array');

    }

    /**
     * validate value for one 'rules' key
     *
     * @param $value
     * @param string|array $structPath
     * @return void
     */
    public function validateRulesValue($value, $structPath)
    {
        if ($this->emptyOrString($value)) {
            return;
        }
        if (is_array($value)) {
            return;
        }

        $this->addError($structPath, 'type of rules must be: null, string or array');
    }

    /**
     * validate the value for a fieldset key
     *
     * @param mixed $value
     * @param string|array $structPath
     * @return void
     */
    protected function validateFieldsetValue($value, $structPath)
    {
        if (!is_string($value)) {
            $this->addError($structPath, 'value for fieldset must be a string');
        }
    }

    /**
     * validate the value for a property.label key
     *
     * @param mixed $value
     * @param string|array $structPath
     * @return void
     */
    protected function validatePropertyLabelValue($value, $structPath)
    {
        if (!$this->emptyOrString($value)) {
            $this->addError($structPath, 'value for property.label must be null or string');
        }
    }

    /**
     * validate the value for a property.hint key
     *
     * @param mixed $value
     * @param string|array $structPath
     * @return void
     */
    protected function validatePropertyHintValue($value, $structPath)
    {
        if (!$this->emptyOrString($value)) {
            $this->addError($structPath, 'value for property.hint must be null or string');
        }
    }

    protected function validatePropertyDefaultValue($value, $structPath)
    {
        if (!is_scalar($value)) {
            $this->addError($structPath, 'value for property.value must be scalar type');
        }
    }

    /**
     * validate if given value is a valid php var name
     *
     * @param mixed $value
     * @param string|array $structPath
     * @return bool
     */
    protected function validateVarname($value, $structPath)
    {
        if (is_string($value) && preg_match('#^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$#', $value)) {
            return true;
        }
        $this->addError($structPath, "name must be valid php variable name");
        return false;
    }

    protected function validateCallbackValue($value, $structPath)
    {

        // allow closures only if self::allowClosures == true
        if (!$this->allowClosures && $value instanceof \Closure) {
            $this->addError($structPath, "closure callback values are not allowed in this struct");
        }

        // let's php itself check if the value can be used in call_user_func
        // https://www.php.net/manual/de/function.is-callable.php
        if (!is_callable($value)) {
            $this->addError($structPath, "callback value must be a callable");
        }
    }

    /**
     * check if value is empty or string
     * can be used for simple empty || string checks
     *
     * @param $value
     * @return bool
     */
    protected function emptyOrString($value)
    {
        if (empty($value) || is_string($value)) {
            return true;
        }
        return false;
    }

    /**
     * @param string|array $attribute **overwrite parent**: if array we build a dot separated string from the given path values
     * @param string $error
     * @return void
     */
    public function addError($attribute, $error = '')
    {
        $errorKey = $this->buildErrorNameFromStructPath($attribute);
        #parent::addError($errorKey, implode(': ', [$errorKey, $error]));
        parent::addError($errorKey, $error);
    }

    /**
     * @param array|string $in
     * @return string
     */
    protected function buildErrorNameFromStructPath($in)
    {
        if (is_array($in)) {
            return implode('.', $in);
        }
        return $in;
    }

    protected static function pathAdd($name, $path)
    {
        if (is_string($path)) {
            $path = [$path];
        }
        $path[] = $name;
        return $path;
    }
}
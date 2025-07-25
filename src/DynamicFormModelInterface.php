<?php
/**
 * @author: Jens Giessmann <jg@handcode.de>
 * @copyright: 2025, Jens Giessmann
 */

namespace handcode\dynamicFormModel;

use yii\widgets\ActiveForm;

interface DynamicFormModelInterface
{
    /**
     * return the formName that is used in ActiveForms for this model
     *
     * @return string
     */
    public function formName();

    /**
     * we need a way to explicitly set the formName to control it independently of the struct
     * e.g. if one create multiple models from the same struct in one form
     *
     * @param $name
     *
     * @return void
     */
    public function setFormName($name);

    /**
     * sets the struct for the model
     *
     * struct can be a php config array or a json string that can be encoded to the php config
     *
     * @param array|string $struct
     *
     * @return bool
     */
    public function setStruct(array|string $struct);

    /**
     * return the defined struct for this model
     *
     * @return array|string|null
     */
    public function getStruct();

    /**
     * validate the given struct
     * - struct can be a php array
     * - a json string that can be decoded to the struct array
     *
     * @param array|string $struct
     * @return array|false struct array or false if not valid
     */
    public function validateStruct(array|string $struct);

    /**
     * get the defaultRule for each attribute that has no rule defined in struct
     *
     * @return array
     */
    public function getDefaultRules();

    /**
     * get the defaultInput config for each attribute that has no input defined in struct
     *
     * @return array
     */
    public function getDefaultInput();

    /**
     * return the ActiveForm fields for the attributes defined
     * in the struct of this model
     *
     * @param ActiveForm $form
     *
     * @return string
     */
    public function formFields(ActiveForm $form);

    /**
     * get object attributes as json from Serializer
     *
     * @return string
     */
    public function toJson();

    /**
     * default should be $this->toJson()
     */
    public function __toString();
}